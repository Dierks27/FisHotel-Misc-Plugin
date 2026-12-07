<?php
/**
 * A fish of a paid invoice finds its bag — on invented products, invoices,
 * tank groups and orders.
 *
 * Checkout splits an invoice into one order line per fish, and that line
 * keeps only a name, a quantity and a price: no shop product and no size.
 * A fish line with no bag from its own product and no size on the line
 * now finds its bag, in this order:
 *
 *   1. the Invoices section's own record of that invoice line (product,
 *      variation, size) — fishotel_invoices_for_order(), one read per order;
 *   2. the Systems tank group the fish was reserved from (`_fh_stay`) — its
 *      product and size, fishotel_cleanroom_stay_sizes(), one read per order;
 *   3. a group-order fish (`_fishotel_fish_id`): the shop product its master
 *      fish is linked to, when that product gives exactly one bag;
 *   4. a standard size written in brackets at the end of the line's name.
 *
 * A product's own Bag size wins over a size. Every reader gets it: the
 * Packing box, Bags::for_item() / item_size() (the Ship Day pick list),
 * fishotel_packing_bag_for_item(), and an Invoice kept as one line.
 * Nothing is written. A line that still has no bag can be given one by
 * hand on the order, and that bag counts; while a fish has no bag the box
 * is not shown as worked out.
 *
 * Run from the plugin root:  php includes/sections/packing/tests/invoice-fish-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Packing\Bags;
use FisHotel\Misc\Sections\Packing\Boxes;
use FisHotel\Misc\Sections\Packing\Lines;
use FisHotel\Misc\Sections\Packing\Order_Box;
use FisHotel\Misc\Sections\Packing\Order_Packing;
use FisHotel\Misc\Sections\Packing\Packing;

$settings = fh_test_settings();
$standard = fh_test_sizes();
$current  = Boxes::current( $settings, null, false );
fh_use_sizes( $standard );
$nonce = wp_create_nonce( Order_Packing::NONCE_ACTION );

/*
 * The Invoices section and the Systems section as Packing meets them:
 * their two contracts, answering from the test's records, counted.
 */
$GLOBALS['fh_inv']        = array();
$GLOBALS['fh_inv_calls']  = array();
$GLOBALS['fh_stays']      = array();
$GLOBALS['fh_stay_calls'] = array();

function fishotel_invoices_for_order( $order_id ) {
	$GLOBALS['fh_inv_calls'][] = (int) $order_id;
	return $GLOBALS['fh_inv'][ (int) $order_id ] ?? array();
}

function fishotel_cleanroom_stay_sizes( $stay_ids ) {
	$ids                        = array_values( array_map( 'intval', (array) $stay_ids ) );
	$GLOBALS['fh_stay_calls'][] = $ids;
	$out                        = array();
	foreach ( $ids as $id ) {
		if ( isset( $GLOBALS['fh_stays'][ $id ] ) ) {
			$out[ $id ] = $GLOBALS['fh_stays'][ $id ];
		}
	}
	return $out;
}

/**
 * One line of an invoice as fishotel_invoices_for_order() hands it out.
 */
function fh_rec( $name, $product = null, $variation = null, $size = null, $stay = null, $kind = 'fish' ) {
	return array(
		'id'           => 0,
		'invoice_id'   => 9,
		'kind'         => $kind,
		'name'         => $name,
		'qty'          => 1,
		'unit_price'   => 10.0,
		'amount'       => 10.0,
		'product_id'   => $product,
		'variation_id' => $variation,
		'species_id'   => null,
		'stay_id'      => $stay,
		'size_slug'    => $size,
		'size_label'   => null,
		'source'       => null === $product ? 'typed' : ( null === $stay ? 'product' : 'tank' ),
		'take_stock'   => false,
		'sort'         => 0,
	);
}

/**
 * The invented catalogue. Bags: 1 Small, 2 Medium, 3 Large, 4 Jumbo; the
 * map: tiny / small → Small, mid → Medium, big → Large; "show" has none.
 */
function fh_inv_catalogue() {
	fh_reset_shop();
	fh_product( new Fh_Fake_Product( 100, 'variable', array( 'pa_size' => array( 'small', 'mid', 'show' ) ) ) );
	fh_product( new Fh_Fake_Product( 101, 'variation', array( 'pa_size' => 'small' ), array(), 100 ) );
	fh_product( new Fh_Fake_Product( 102, 'variation', array( 'pa_size' => 'mid' ), array( '_fh_bag_size' => '3' ), 100 ) ); // Its own Bag size: Large.
	fh_product( new Fh_Fake_Product( 103, 'variation', array( 'pa_size' => 'show' ), array(), 100 ) );
	fh_product( new Fh_Fake_Product( 110, 'simple', array( 'pa_size' => array( 'big' ) ) ) );
	fh_product( new Fh_Fake_Product( 200, 'variable', array( 'pa_size' => array( 'small', 'mid' ) ) ) );
	fh_product( new Fh_Fake_Product( 201, 'variation', array( 'pa_size' => 'small' ), array(), 200 ) );
	fh_product( new Fh_Fake_Product( 202, 'variation', array( 'pa_size' => 'mid' ), array(), 200 ) );
	fh_product( new Fh_Fake_Product( 210, 'variable', array( 'pa_size' => array( 'tiny', 'small' ) ) ) );
	fh_product( new Fh_Fake_Product( 211, 'variation', array( 'pa_size' => 'tiny' ), array(), 210 ) );
	fh_product( new Fh_Fake_Product( 212, 'variation', array( 'pa_size' => 'small' ), array(), 210 ) );
	fh_product( new Fh_Fake_Product( 140, 'simple' ) );
	fh_product( new Fh_Fake_Product( 150, 'simple' ) );
	// Group-order fish (posts, read through get_post_meta(), which the fakes answer from this registry):
	// fish 900 → master 901 → product 210 (both sizes give Small); 902 → 903 → 200 (Small or Medium); 904 → 905 → 110.
	fh_product( new Fh_Fake_Product( 900, 'post', array(), array( '_master_id' => '901' ) ) );
	fh_product( new Fh_Fake_Product( 901, 'post', array(), array( '_wc_product_id' => '210' ) ) );
	fh_product( new Fh_Fake_Product( 902, 'post', array(), array( '_master_id' => '903' ) ) );
	fh_product( new Fh_Fake_Product( 903, 'post', array(), array( '_wc_product_id' => '200' ) ) );
	fh_product( new Fh_Fake_Product( 904, 'post', array(), array( '_master_id' => '905' ) ) );
	fh_product( new Fh_Fake_Product( 905, 'post', array(), array( '_wc_product_id' => '110' ) ) );
	$GLOBALS['fh_terms'] = array(
		100 => array( 'quarantined-fish' ),
		110 => array( 'inverts' ),
		200 => array( 'quarantined-fish' ),
		210 => array( 'quarantined-fish' ),
		140 => array( 'invoices' ),
		150 => array( 'stickers' ),
	);
	$GLOBALS['fh_inv']        = array();
	$GLOBALS['fh_inv_calls']  = array();
	$GLOBALS['fh_stays']      = array();
	$GLOBALS['fh_stay_calls'] = array();
	Order_Packing::forget();
}

/**
 * A split invoice fish line (as the theme writes it at checkout).
 */
function fh_inv_line( $id, $name, $qty, $invoice, array $more = array() ) {
	return new Fh_Fake_Item( $id, $name, $qty, 0, array_merge( array( '_fh_invoice_fish' => '1', '_fh_invoice_product_id' => (string) $invoice, '_fh_invoice_title' => 'Sample Invoice' ), $more ) );
}

/**
 * An order whose lines know it.
 */
function fh_inv_order( $id, array $items, array $meta = array() ) {
	foreach ( $items as $item ) {
		$item->order_id = $id;
	}
	return fh_order( new Fh_Fake_Order( $id, $items, $meta ) );
}

function fh_suggest_inv( $order ) {
	return Order_Packing::for_order( $order, $GLOBALS['settings'], $GLOBALS['standard'], $GLOBALS['current'] );
}

/**
 * "qty × name → bag (where it was found)" of every fish line.
 */
function fh_inv_lines( array $result ) {
	$out = array();
	foreach ( $result['lines'] as $line ) {
		$out[] = $line['qty'] . ' × ' . $line['name'] . ' → ' . ( $line['bag'] ? $line['bag']['name'] . ( '' !== (string) ( $line['bag']['found'] ?? '' ) ? ' (' . $line['bag']['found'] . ')' : '' ) : 'none' );
	}
	return $out;
}

$lookup = '\\FisHotel\\Misc\\Sections\\Packing\\Lookup';

echo "1. What is read from a name and from the reservation (pure)\n";
check( 'the lookup is there', class_exists( $lookup ) );
if ( class_exists( $lookup ) ) {
	$sizes = $standard['sizes'];
	check_same( 'a size in brackets at the end of the name, written as its label', 'small', $lookup::name_size( 'Sample Clown Goby (Small (1-2"))', $sizes ) );
	check_same( '… or as its slug', 'mid', $lookup::name_size( 'Sample Clown Goby (mid)', $sizes ) );
	check_same( 'brackets that are not a standard size give none', '', $lookup::name_size( 'Sample Clown Goby (huge)', $sizes ) );
	check_same( 'a size that is not in brackets at the end gives none', '', $lookup::name_size( 'Sample Clown Goby Small', $sizes ) . $lookup::name_size( 'Sample (Small) Clown Goby', $sizes ) );
	check_same( 'an empty or odd name gives none', '', $lookup::name_size( '', $sizes ) . $lookup::name_size( array( 'x' ), $sizes ) . $lookup::name_size( '()', $sizes ) );
	check_same( 'the reservation as the JSON the theme stores: its tank groups in order', array( 7, 8 ), $lookup::stay_ids( '{"7":1,"8":2}' ) );
	check_same( '… or as an array', array( 9 ), $lookup::stay_ids( array( 9 => 1 ) ) );
	check_same( '… nothing readable gives none', array(), array_merge( $lookup::stay_ids( 'junk' ), $lookup::stay_ids( '' ), $lookup::stay_ids( '{"0":1,"x":2}' ) ) );
}

echo "2. A builder invoice paid as one line per fish\n";
fh_inv_catalogue();
$GLOBALS['fh_inv'][600] = array(
	array(
		'id'         => 9,
		'product_id' => 141,
		'lines'      => array(
			fh_rec( 'Tank Goby (Small (1-2"))', 100, 101, 'small', 5 ),
			fh_rec( 'Shop Goby', 100, 102, 'mid' ),
			fh_rec( 'Typed Wrasse (Big)' ),
			fh_rec( 'Typed Blenny' ),
			fh_rec( 'Tank Goby (Small (1-2"))', 110, null, 'big', 6 ),
			fh_rec( 'lost fish', null, null, null, null, 'credit' ),
		),
	),
);
$order  = fh_inv_order(
	600,
	array(
		fh_inv_line( 1, 'Tank Goby (Small (1-2"))', 1, 141 ),
		fh_inv_line( 2, 'Shop Goby', 2, 141 ),
		fh_inv_line( 3, 'Typed Wrasse (Big)', 1, 141 ),
		fh_inv_line( 4, 'Typed Blenny', 1, 141 ),
		fh_inv_line( 5, 'Tank Goby (Small (1-2"))', 1, 141 ),
	)
);
$result = fh_suggest_inv( $order );
check_same(
	'each fish finds its bag: the invoice\'s record (the variation\'s own Bag size wins over the size), the size in the name, none for a typed fish with no size; two fish of the same name are told apart by their place',
	array( '1 × Tank Goby (Small (1-2")) → Small (invoice)', '2 × Shop Goby → Large (invoice)', '1 × Typed Wrasse (Big) → Large (name)', '1 × Typed Blenny → none', '1 × Tank Goby (Small (1-2")) → Large (invoice)' ),
	fh_inv_lines( $result )
);
check_same( 'the line says its size', array( 'small', 'mid', 'big', '', 'big' ), array_column( $result['lines'], 'size' ) );
check_same( 'the Invoices section was asked once for the whole order', array( 600 ), $GLOBALS['fh_inv_calls'] );
check( 'a box is worked out with them, and the typed fish with no size is the one named as missing', array( 'Typed Blenny' ) === array_column( $result['incomplete'], 'name' ) && 1 === count( $result['boxes'] ), fh_test_export( $result['incomplete'] ) );
check( 'working it out wrote nothing: not to the order, a line or a product', array() === $order->writes() && array() === $order->items[1]->writes && 0 === wc_get_product( 102 )->meta_saves && 0 === wc_get_product( 101 )->meta_saves );

echo "3. The Ship Day pick list asks line by line, and gets the same bag\n";
$bag = Bags::for_item( $order->items[1], $settings, $standard );
check( 'Bags::for_item() of the tank-picked fish: Small, found on the invoice', is_array( $bag ) && 1 === $bag['id'] && 'invoice' === ( $bag['found'] ?? '' ), fh_test_export( $bag ) );
check_same( 'Bags::item_size() of it: its size', 'small', Bags::item_size( $order->items[1], $standard ) );
check_same( 'Bags::item_bag() of the shop-picked fish: Large (its variation\'s own)', 3, Bags::item_bag( $order->items[2], $settings, $standard )['id'] ?? null );
Packing::set_enabled( true );
$picked = fishotel_packing_bag_for_item( $order->items[3] );
check( 'fishotel_packing_bag_for_item() (what the pick list calls): the typed fish with a size in its name gets Large', is_array( $picked ) && 3 === ( $picked['min']['id'] ?? 0 ), fh_test_export( $picked ) );
check( 'the typed fish with no size still has none', null === fishotel_packing_bag_for_item( $order->items[4] ) );
check_same( 'all of that asked the Invoices section no more: once per order, per request', array( 600 ), $GLOBALS['fh_inv_calls'] );

echo "4. The Invoices section off: the tank group the fish was reserved from\n";
fh_inv_catalogue();
$GLOBALS['fh_stays'] = array(
	7 => array( 'product_id' => 100, 'size_slug' => 'mid' ),
	8 => array( 'product_id' => 0, 'size_slug' => 'small' ),
	9 => array( 'product_id' => 110, 'size_slug' => '' ),
);
$order  = fh_inv_order(
	601,
	array(
		fh_inv_line( 1, 'Reserved Goby', 1, 142, array( '_fh_stay' => '{"7":1}', '_fh_stay_seen' => '1700000000' ) ),
		fh_inv_line( 2, 'Reserved Chromis', 2, 142, array( '_fh_stay' => array( 8 => 2 ) ) ),
		fh_inv_line( 3, 'Reserved Snail', 1, 142, array( '_fh_stay' => '{"9":1}' ) ),
		fh_inv_line( 4, 'Name Only Tang (show)', 1, 142 ),
	)
);
$result = fh_suggest_inv( $order );
check_same(
	'the group\'s product and size: the variation of that size with its own Bag size; a group with only a size: the map; a group with a simple product: its size',
	array( '1 × Reserved Goby → Large (tank)', '2 × Reserved Chromis → Small (tank)', '1 × Reserved Snail → Large (tank)', '1 × Name Only Tang (show) → none' ),
	fh_inv_lines( $result )
);
check_same( 'the tank groups of the whole order were asked for in one read', array( array( 7, 8, 9 ) ), $GLOBALS['fh_stay_calls'] );
check( 'a size from the name with no bag in the map: named as that, not as "no bag size"', 'show' === $result['lines'][3]['size'] && false !== strpos( (string) $result['incomplete'][0]['reason'], 'Show (5"+)' ), fh_test_export( $result['incomplete'] ) );

echo "5. The invoice record comes first; the tank group only when it gives nothing\n";
fh_inv_catalogue();
$GLOBALS['fh_stays']    = array( 7 => array( 'product_id' => 100, 'size_slug' => 'mid' ) );
$GLOBALS['fh_inv'][602] = array(
	array(
		'id'         => 10,
		'product_id' => 143,
		'lines'      => array( fh_rec( 'Both Goby', 100, 101, 'small', 7 ), fh_rec( 'Show Goby', 100, 103, 'show', 7 ) ),
	),
);
$order  = fh_inv_order(
	602,
	array(
		fh_inv_line( 1, 'Both Goby', 1, 143, array( '_fh_stay' => '{"7":1}' ) ),
		fh_inv_line( 2, 'Show Goby', 1, 143, array( '_fh_stay' => '{"7":1}' ) ),
	)
);
$result = fh_suggest_inv( $order );
check_same( 'the record\'s Small wins over the group\'s Large; a record with no bag falls through to the group', array( '1 × Both Goby → Small (invoice)', '1 × Show Goby → Large (tank)' ), fh_inv_lines( $result ) );

echo "6. A group-order fish\n";
fh_inv_catalogue();
$order  = fh_inv_order(
	603,
	array(
		new Fh_Fake_Item( 1, 'Batch Goby', 1, 0, array( '_fishotel_fish_id' => '900' ) ),
		new Fh_Fake_Item( 2, 'Batch Mixed', 1, 0, array( '_fishotel_fish_id' => '902' ) ),
		new Fh_Fake_Item( 3, 'Batch Snail', 1, 0, array( '_fishotel_fish_id' => '904' ) ),
		new Fh_Fake_Item( 4, 'Batch Mixed (Big)', 1, 0, array( '_fishotel_fish_id' => '902' ) ),
	)
);
$result = fh_suggest_inv( $order );
check_same(
	'its master\'s shop product when that gives exactly one bag (two sizes, both Small; a simple product\'s size); a product of several bags gives none, and the size in the name decides',
	array( '1 × Batch Goby → Small (batch)', '1 × Batch Mixed → none', '1 × Batch Snail → Large (batch)', '1 × Batch Mixed (Big) → Large (name)' ),
	fh_inv_lines( $result )
);
check_same( 'a group-order order has no invoice and no reservation: nothing else is asked', array( array(), array() ), array( array_values( array_diff( $GLOBALS['fh_inv_calls'], array( 603 ) ) ), $GLOBALS['fh_stay_calls'] ) );

echo "7. An Invoice kept as one line\n";
fh_inv_catalogue();
$GLOBALS['fh_stays']    = array( 7 => array( 'product_id' => 100, 'size_slug' => 'mid' ) );
$GLOBALS['fh_inv'][604] = array(
	array(
		'id'         => 11,
		'product_id' => 140,
		'lines'      => array( fh_rec( 'Kept Goby', 100, 101, 'small' ) ),
	),
);
$snapshot               = wp_json_encode(
	array(
		array( 'name' => 'Kept Goby', 'qty' => 1, 'price' => 10, 'kind' => 'fish' ),
		array( 'name' => 'Credit: lost fish', 'qty' => 1, 'price' => -5, 'kind' => 'credit' ),
		array( 'name' => 'Kept Tang', 'qty' => 2, 'price' => 10, 'kind' => 'fish' ),
		array( 'name' => 'Kept Wrasse (Big)', 'qty' => 1, 'price' => 10, 'kind' => 'fish' ),
		array( 'name' => 'Kept Blenny', 'qty' => 1, 'price' => 10, 'kind' => 'fish' ),
	)
);
$order                  = fh_inv_order(
	604,
	array( new Fh_Fake_Item( 1, 'Kept Invoice (1/2/26)', 1, 140, array( '_fh_invoice_lines' => $snapshot, '_fh_invoice_product_id' => '140', '_fh_stay_2' => '{"7":2}' ) ) )
);
$result                 = fh_suggest_inv( $order );
check_same(
	'each fish of the snapshot: the invoice\'s record, the tank group of its own place ("_fh_stay_2"), the size in its name, none',
	array( '1 × Kept Goby → Small (invoice)', '2 × Kept Tang → Large (tank)', '1 × Kept Wrasse (Big) → Large (name)', '1 × Kept Blenny → none' ),
	fh_inv_lines( $result )
);
check( 'still nothing written', array() === $order->writes() && array() === $order->items[1]->writes );

echo "8. Every other line is as before, and asks nobody\n";
fh_inv_catalogue();
$order  = fh_inv_order(
	605,
	array(
		new Fh_Fake_Item( 1, 'Shop Goby - Small', 2, 100, array( 'pa_size' => 'small' ), 101 ),
		new Fh_Fake_Item( 2, 'Shop Goby - Show', 1, 100, array( 'pa_size' => 'show', '_fh_stay' => '{"7":1}' ), 103 ),
		new Fh_Fake_Item( 3, 'Typed With Size', 1, 0, array( '_fh_invoice_fish' => '1', '_fh_invoice_product_id' => '141', 'pa_size' => 'mid' ) ),
	)
);
$result = fh_suggest_inv( $order );
check_same( 'a shop line keeps its product\'s bag; a size on the line still decides', array( '2 × Shop Goby - Small → Small', '1 × Shop Goby - Show → none', '1 × Typed With Size → Medium' ), fh_inv_lines( $result ) );
check_same( 'no invoice read and no tank group read for them', array( array(), array() ), array( $GLOBALS['fh_inv_calls'], $GLOBALS['fh_stay_calls'] ) );

echo "9. A fish that still has no bag: chosen by hand on the order\n";
fh_inv_catalogue();
fh_login( 5, array( 'manage_woocommerce' ) );
$order  = fh_inv_order(
	610,
	array(
		fh_inv_line( 1, 'Typed Blenny', 1, 144 ),
		new Fh_Fake_Item( 2, 'Shop Goby - Small', 1, 100, array( 'pa_size' => 'small' ), 101 ),
	)
);
$result = fh_suggest_inv( $order );
check( 'before: no bag, and the suggestion is incomplete', null === $result['lines'][0]['bag'] && false === $result['complete'] && '610-1-0' === $result['lines'][0]['key'] );
$post = array(
	'_wpnonce' => $nonce,
	'order_id' => '610',
	'op'       => 'bag',
	'line'     => '610-1-0',
	'bag'      => '2',
);
$out  = Order_Packing::confirm_request( $post );
check( 'choosing Medium for it is accepted and stored where the bags chosen by hand are kept — the one write, the owner\'s click', 200 === $out['status'] && array( 'update_meta_data:_fh_packing_bags', 'save' ) === $order->writes() && array( '610-1-0' => 2 ) === $order->meta['_fh_packing_bags'] && array() === $order->items[1]->writes, fh_test_export( array( $out['status'], $out['message'] ?? '', $order->writes() ) ) );
Order_Packing::forget();
$result = fh_suggest_inv( $order );
check( 'that bag IS the line\'s bag: chosen by hand, one bag, counted', is_array( $result['lines'][0]['bag'] ) && 2 === $result['lines'][0]['bag']['id'] && 'hand' === $result['lines'][0]['bag']['source'] && 1 === $result['lines'][0]['bags'], fh_test_export( $result['lines'][0] ) );
check( 'the bag count and the box take it: 1 × Small + 1 × Medium, complete', array( array( 1, 1 ), array( 2, 1 ) ) === array_map( static function ( $b ) { return array( $b['id'], $b['count'] ); }, $result['bags'] ) && 2 === $result['bag_total'] && true === $result['complete'] && array() === $result['incomplete'] && 1 === count( $result['boxes'] ), fh_test_export( $result['bags'] ) );
check( 'the box planner keeps it: the line uses Medium', array( 2 ) === array_column( $result['lines'][0]['use'], 'id' ) && 2 === $result['lines'][0]['chosen'], fh_test_export( $result['lines'][0]['use'] ) );
$picked = fishotel_packing_bag_for_item( $order->items[1] );
check( 'fishotel_packing_bag_for_item() (the pick list) gives the bag chosen by hand', is_array( $picked ) && 2 === $picked['id'] && true === $picked['chosen_by_hand'], fh_test_export( $picked ) );
ob_start();
( new Order_Box() )->render_meta_box( $order );
$html = (string) ob_get_clean();
check( 'the Packing box shows it as chosen by hand, with its dropdown on Medium', false !== strpos( $html, 'chosen by hand' ) && 1 === preg_match( '/data-line="610-1-0"/', $html ) && 1 === preg_match( '/<option value="2" selected=["\']selected["\']>Medium/', $html ) );
$order->calls = array();
$out          = Order_Packing::confirm_request( array( 'bag' => '' ) + $post );
Order_Packing::forget();
$result = fh_suggest_inv( $order );
check( 'back to Auto: the choice goes, and the line has no bag again', 200 === $out['status'] && array( 'delete_meta_data:_fh_packing_bags', 'save' ) === $order->writes() && null === $result['lines'][0]['bag'] && false === $result['complete'] );

echo "10. While a fish has no bag, the box does not look worked out\n";
$html = Order_Box::render_body( $order );
check( 'the dropdown is on the "No bag size" line, so a bag can be chosen there', 1 === preg_match( '/No bag size.*data-line="610-1-0"/s', $html ), substr( strip_tags( $html ), 0, 600 ) );
check( 'no box is shown as so many percent full, and there is no "Confirm this box" button', false === strpos( $html, 'fh-pack-meter' ) && false === strpos( $html, '% full' ) && false === strpos( $html, 'Confirm this box' ), substr( strip_tags( $html ), 0, 900 ) );
check( 'it says which fish is missing and that choosing its bag finishes the suggestion', false !== strpos( $html, 'Typed Blenny' ) && false !== stripos( $html, 'choose' ) && false !== strpos( $html, 'finish' ) );
check( 'the box can still be chosen by hand', false !== strpos( $html, 'Use this box' ) );
check_same( 'the message keeps "incomplete" and says what to do', 1, count( preg_grep( '/^1 fish line has no bag size, so the suggestion is incomplete: 1 × Typed Blenny\. Choose a bag for it in the list above to finish the suggestion\.$/', $result['messages'] ) ) );

echo "11. Which lines are fish — for the \"Lost this fish?\" link on the order screen\n";
fh_inv_catalogue();
$order = fh_inv_order(
	620,
	array(
		new Fh_Fake_Item( 1, 'Shop Goby - Small', 1, 100, array(), 101 ),
		fh_inv_line( 2, 'Typed Blenny', 1, 144 ),
		new Fh_Fake_Item( 3, 'Sample Sticker', 1, 150, array( '_fh_sticker' => 'free', 'Sticker' => 'Free with fish order' ) ),
		new Fh_Fake_Item( 4, 'Credit: lost fish', 1, 0, array( '_fh_invoice_credit' => '1' ) ),
		new Fh_Fake_Item( 5, 'Kept Invoice (1/2/26)', 1, 140 ),
		new Fh_Fake_Item( 6, 'Batch Goby', 1, 0, array( '_fishotel_fish_id' => '900' ) ),
		new Fh_Fake_Item( 7, 'Something with no product', 1, 0 ),
	)
);
check( 'the contract is there', function_exists( 'fishotel_packing_is_fish_line' ) );
if ( function_exists( 'fishotel_packing_is_fish_line' ) ) {
	$answers = array();
	foreach ( $order->items as $item ) {
		$answers[ $item->get_name() ] = fishotel_packing_is_fish_line( $item );
	}
	check_same(
		'a shop fish, an invoice fish, an Invoice kept as one line and a group-order fish are fish; a sticker, a credit and a line nothing says is a fish are not — the Packing box\'s own rule',
		array( 'Shop Goby - Small' => true, 'Typed Blenny' => true, 'Sample Sticker' => false, 'Credit: lost fish' => false, 'Kept Invoice (1/2/26)' => true, 'Batch Goby' => true, 'Something with no product' => false ),
		$answers
	);
	Packing::set_enabled( false );
	check( 'it answers the same while the Packing section is switched off (the link is not a packing matter)', true === fishotel_packing_is_fish_line( $order->items[1] ) && false === fishotel_packing_is_fish_line( $order->items[3] ) );
	Packing::set_enabled( true );
	check( 'something that is not an order line is not a fish', false === fishotel_packing_is_fish_line( null ) && false === fishotel_packing_is_fish_line( 'x' ) );
	check( 'asking wrote nothing', array() === $order->writes() && array() === $order->items[3]->writes );
}

fh_finish();
