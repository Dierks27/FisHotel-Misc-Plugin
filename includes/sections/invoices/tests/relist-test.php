<?php
/**
 * Put the fish of a cancelled invoice back for sale — only when asked.
 *
 * The owner: "I would love something that would ask me when I am
 * cancelling the invoice if I want the fish to be listed. And if so they
 * get listed." The shop's stock never changes on its own: only the
 * explicit click "Put the ticked fish back for sale" (or "Yes, list
 * them" on the notice) raises it, with WooCommerce's own
 * wc_update_product_stock(), once per invoice line.
 *
 *   1. Which shop product or size an invoice line's stock is counted on.
 *   2. The dialog's lines: the tick, ticked by default, and why not.
 *   3. "Reserve sold fish…" on and off.
 *   4. Two lines sharing one stock: the room is shared.
 *   5. Put back: only the ticked lines, the right stock, notes, never twice.
 *   6. Every cancel route: the Trash here, Withdraw, the Trash on the
 *      product screen and in the list (with the dialog's answer), bulk
 *      Trash / no answer / a bad nonce / no capability (the notice),
 *      Delete permanently, and a paid invoice (never asked).
 *   7. The notice: Yes / No, its nonce and capability.
 *   8. Restore from the Trash: take them off sale again, never below 0.
 *   9. The AJAX: capability, nonce, the preview.
 *  10. The Today line.
 *
 * Every name and number is invented.
 *
 * Run from the plugin root:  php includes/sections/invoices/tests/relist-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Invoices\Admin;
use FisHotel\Misc\Sections\Invoices\Publisher;
use FisHotel\Misc\Sections\Invoices\Relist;
use FisHotel\Misc\Sections\Invoices\Relist_Site;
use FisHotel\Misc\Sections\Invoices\Settings;
use FisHotel\Misc\Sections\Invoices\Shop;
use FisHotel\Misc\Sections\Invoices\Tests\Fake_Store;
use FisHotel\Misc\Sections\Invoices\Tests\Fake_Tanks;

const USER  = 8;
const OTHER = 9;
const TODAY = '2026-12-03';

$GLOBALS['fh_now']                               = '2026-12-03 10:00:00';
$GLOBALS['fh_user_caps']['manage_woocommerce'] = array( USER );
$GLOBALS['fh_current_user']                      = USER;

check( 'class Relist exists', class_exists( Relist::class ) );
check( 'class Relist_Site exists', class_exists( Relist_Site::class ) );
if ( ! class_exists( Relist::class ) || ! class_exists( Relist_Site::class ) ) {
	fh_finish();
}

/* ------------------------------------------------------------------ */
/*  The shop and the tanks                                             */
/* ------------------------------------------------------------------ */

/**
 * A shop with the fish products and a tank group for each.
 *
 * @return array
 */
function shop_world() {
	$world = fh_wc_world();
	$cat   = $world['cat_fish'];

	// A variable fish whose sizes count their own stock (0: invoiced).
	$w['tang']    = fh_wc_product( array( 'name' => 'Test Clown Tang', 'category_ids' => array( $cat ) ), array(), 'WC_Product_Variable' );
	$w['tang_s']  = fh_wc_product( array( 'name' => 'Test Clown Tang - 2-3', 'parent_id' => $w['tang'], 'regular_price' => '80', 'attributes' => array( 'pa_size' => '2-3' ), 'manage_stock' => true, 'stock_quantity' => 0, 'stock_status' => 'outofstock' ), array(), 'WC_Product_Variation' );
	$w['tang_m']  = fh_wc_product( array( 'name' => 'Test Clown Tang - 3-4', 'parent_id' => $w['tang'], 'regular_price' => '95', 'attributes' => array( 'pa_size' => '3-4' ), 'manage_stock' => true, 'stock_quantity' => 2 ), array(), 'WC_Product_Variation' );
	$GLOBALS['fh_wc']['products'][ $w['tang'] ]['data']['children'] = array( $w['tang_s'], $w['tang_m'] );

	// A variable fish whose sizes count on the parent.
	$w['hawk']   = fh_wc_product( array( 'name' => 'Test Hawkfish', 'category_ids' => array( $cat ), 'manage_stock' => true, 'stock_quantity' => 0 ), array(), 'WC_Product_Variable' );
	$w['hawk_m'] = fh_wc_product( array( 'name' => 'Test Hawkfish - 3-4', 'parent_id' => $w['hawk'], 'regular_price' => '40', 'attributes' => array( 'pa_size' => '3-4' ), 'manage_stock' => 'parent' ), array(), 'WC_Product_Variation' );
	$GLOBALS['fh_wc']['products'][ $w['hawk'] ]['data']['children'] = array( $w['hawk_m'] );

	// A variable fish with two variations of the same size (cannot tell which).
	$w['twin']   = fh_wc_product( array( 'name' => 'Test Twin Blenny', 'category_ids' => array( $cat ) ), array(), 'WC_Product_Variable' );
	$w['twin_a'] = fh_wc_product( array( 'name' => 'Test Twin Blenny - 2-3 a', 'parent_id' => $w['twin'], 'regular_price' => '20', 'attributes' => array( 'pa_size' => '2-3' ), 'manage_stock' => true, 'stock_quantity' => 0 ), array(), 'WC_Product_Variation' );
	$w['twin_b'] = fh_wc_product( array( 'name' => 'Test Twin Blenny - 2-3 b', 'parent_id' => $w['twin'], 'regular_price' => '20', 'attributes' => array( 'pa_size' => '2-3' ), 'manage_stock' => true, 'stock_quantity' => 0 ), array(), 'WC_Product_Variation' );
	$GLOBALS['fh_wc']['products'][ $w['twin'] ]['data']['children'] = array( $w['twin_a'], $w['twin_b'] );

	$simple = static function ( $name, $stock, $managed = true, $price = '30' ) use ( $cat ) {
		return fh_wc_product( array( 'name' => $name, 'regular_price' => $price, 'category_ids' => array( $cat ), 'manage_stock' => $managed, 'stock_quantity' => $managed ? $stock : null ) );
	};
	$w['goby']    = $simple( 'Test Coral Goby', 0 );
	$w['wrasse']  = $simple( 'Test Sand Wrasse', null, false );
	$w['fire']    = $simple( 'Test Fire Goby', 0 );
	$w['damsel']  = $simple( 'Test Lemon Damsel', 0 );
	$w['dotty']   = $simple( 'Test Royal Dottyback', 1 );
	$w['jaw']     = $simple( 'Test Pearl Jawfish', 0 );
	$w['yellow']  = $simple( 'Test Yellow Tang', 3 );
	$w['chromis'] = $simple( 'Test Blue Chromis', 0 );

	return array_merge( $world, $w );
}

/**
 * A tank group as Tanks::group() hands it out.
 */
function grp( $id, $species, $product, $size, $alive, $tank ) {
	return array(
		'stay_id'    => $id,
		'species'    => $species,
		'size_slug'  => $size,
		'size_label' => null === $size ? null : $size . '"',
		'alive'      => $alive,
		'tank'       => $tank,
		'order_ref'  => '',
		'product_id' => $product,
		'needs_id'   => false,
		'for_sale'   => true,
		'open'       => true,
	);
}

function tanks_for( array $w ) {
	$tanks         = new Fake_Tanks();
	$tanks->groups = array(
		grp( 11, 'Test Clown Tang', $w['tang'], '2-3', 2, 12 ),
		grp( 12, 'Test Coral Goby', $w['goby'], null, 1, 14 ),
		grp( 13, 'Test Sand Wrasse', $w['wrasse'], null, 1, 15 ),
		grp( 14, 'Test Hawkfish', $w['hawk'], '3-4', 1, 16 ),
		grp( 15, 'Test Twin Blenny', $w['twin'], '2-3', 1, 17 ),
		grp( 16, 'Test Fire Goby', $w['fire'], null, 1, 18 ), // 2 on the invoice, 1 died.
		grp( 17, 'Test Lemon Damsel', $w['damsel'], null, 1, 19 ),
		grp( 18, 'Test Royal Dottyback', $w['dotty'], null, 1, 20 ),
		grp( 19, 'Test Pearl Jawfish', $w['jaw'], null, 1, 21 ),
	);
	$tanks->counts = array(
		19 => array(
			'qty'     => 1,
			'orders'  => array( '4101' ),
			'invoice' => 0,
		),
	);
	return $tanks;
}

function tank_line( $name, $stay, $product, $qty = 1, $size = null, $variation = 0 ) {
	return array(
		'kind'         => 'fish',
		'name'         => $name,
		'qty'          => $qty,
		'unit_price'   => '30',
		'source'       => 'tank',
		'stay_id'      => $stay,
		'product_id'   => $product,
		'variation_id' => $variation,
		'size_slug'    => $size,
		'size_label'   => null === $size ? '' : $size . '"',
	);
}

function invoice_form( array $w, $handle = 'Tester', array $lines = null ) {
	return array(
		'handle'         => $handle,
		'customer_name'  => $handle . ' Person',
		'customer_email' => strtolower( $handle ) . '@example.test',
		'shipping'       => 'premium',
		'flat_on'        => false,
		'lines'          => null !== $lines ? $lines : array(
			tank_line( 'Test Clown Tang 2-3"', 11, $w['tang'], 1, '2-3', $w['tang_s'] ),
			tank_line( 'Test Coral Goby', 12, $w['goby'] ),
			tank_line( 'Test Sand Wrasse', 13, $w['wrasse'] ),
			tank_line( 'Test Hawkfish 3-4"', 14, $w['hawk'], 1, '3-4' ),
			tank_line( 'Test Twin Blenny 2-3"', 15, $w['twin'], 1, '2-3' ),
			tank_line( 'Test Fire Goby', 16, $w['fire'], 2 ),
			tank_line( 'Test Lemon Damsel', 17, $w['damsel'] ),
			tank_line( 'Test Royal Dottyback', 18, $w['dotty'] ),
			tank_line( 'Test Pearl Jawfish', 19, $w['jaw'] ),
			array( 'kind' => 'fish', 'name' => 'Test Yellow Tang', 'qty' => 1, 'unit_price' => '60', 'source' => 'product', 'product_id' => $w['yellow'], 'take_stock' => true ),
			array( 'kind' => 'fish', 'name' => 'Test Blue Chromis', 'qty' => 2, 'unit_price' => '9', 'source' => 'product', 'product_id' => $w['chromis'] ),
			array( 'kind' => 'fish', 'name' => 'Test Mystery Fish', 'qty' => 1, 'unit_price' => '5' ),
			array( 'kind' => 'credit', 'name' => 'lost Test Wrasse', 'unit_price' => '10' ),
			array( 'kind' => 'note', 'name' => 'Ships Tuesday' ),
		),
	);
}

/**
 * A fresh world: one published invoice with every kind of line, and a
 * second customer's published invoice holding the Lemon Damsel.
 *
 * @return array
 */
function fresh() {
	$w         = shop_world();
	$store     = new Fake_Store();
	$shop      = new Shop();
	$tanks     = tanks_for( $w );
	$settings  = Settings::defaults();
	$publisher = new Publisher( $store, $shop, $tanks, $settings );

	$check = $publisher->precheck( invoice_form( $w ), USER, TODAY );
	$done  = $publisher->publish( $check['id'], $check['token'], array_keys( (array) ( $check['report']['dup_keys'] ?? array() ) ), USER, TODAY );
	check( 'setup: the invoice is published', ! empty( $done['ok'] ), fh_test_export( $done ) );

	$other_check = $publisher->precheck( invoice_form( $w, 'Otherone', array( tank_line( 'Test Lemon Damsel', 17, $w['damsel'] ) ) ), USER, TODAY );
	$other       = $publisher->publish( $other_check['id'], $other_check['token'], (array) ( $other_check['report']['dup_keys'] ?? array() ), USER, TODAY );
	check( 'setup: the other customer\'s invoice is published', ! empty( $other['ok'] ), fh_test_export( $other ) );

	delete_option( Relist::OPTION );
	delete_option( Relist::PENDING_OPTION );
	$GLOBALS['fh_wc']['stock_calls'] = array();
	$_REQUEST                        = array();
	$_POST                           = array();
	$_GET                            = array();
	Relist_Site::use_services( $store, $shop, $tanks );
	Relist_Site::forget();
	Admin::stand_in( $store, $shop, $tanks );

	return array(
		'w'         => $w,
		'store'     => $store,
		'shop'      => $shop,
		'tanks'     => $tanks,
		'publisher' => $publisher,
		'id'        => (int) $done['id'],
		'product'   => (int) $done['product_id'],
		'other'     => (int) $other['id'],
	);
}

function rows_by_name( array $ask ) {
	$out = array();
	foreach ( (array) ( $ask['rows'] ?? array() ) as $row ) {
		$out[ $row['name'] ] = $row;
	}
	return $out;
}

function stock_of( $id ) {
	return $GLOBALS['fh_wc']['products'][ (int) $id ]['data']['stock_quantity'];
}

function line_id( $store, $invoice_id, $name ) {
	foreach ( $store->lines( $invoice_id ) as $line ) {
		if ( $line['name'] === $name ) {
			return (int) $line['id'];
		}
	}
	return 0;
}

/**
 * Delete permanently: the hook runs while the product is still there, then it is gone.
 */
function delete_for_good( array $t ) {
	Relist_Site::on_before_delete( $t['product'] );
	unset( $GLOBALS['fh_wc']['products'][ $t['product'] ] );
}

function answer_request( $id, $choice, array $line_ids, $nonce = null ) {
	$_REQUEST = array(
		'fh_relist'       => $choice,
		'fh_relist_lines' => implode( ',', $line_ids ),
		'fh_relist_nonce' => null === $nonce ? wp_create_nonce( Relist::nonce_action( $id ) ) : $nonce,
	);
}

/* ================================================================== */
echo "1. Which stock an invoice line is counted on\n";
/* ================================================================== */

$t  = fresh();
$w  = $t['w'];
$sh = $t['shop'];

$to = $sh->stock_target( $w['tang'], $w['tang_s'], '2-3' );
check_same( 'a size that counts its own stock: that variation', array( true, $w['tang_s'] ), array( $to['ok'], $to['id'] ) );
$to = $sh->stock_target( $w['tang'], 0, '2-3' );
check_same( 'no variation on the line: found by its size', array( true, $w['tang_s'] ), array( $to['ok'], $to['id'] ) );
$to = $sh->stock_target( $w['hawk'], 0, '3-4' );
check_same( 'a size counted on its parent: the parent', array( true, $w['hawk'] ), array( $to['ok'], $to['id'] ) );
$to = $sh->stock_target( $w['goby'], 0, null );
check_same( 'a simple product that counts stock: itself', array( true, $w['goby'] ), array( $to['ok'], $to['id'] ) );
$to = $sh->stock_target( $w['wrasse'], 0, null );
check( 'a product that does not count stock: no', ! $to['ok'] );
check_contains( '  … and it says to set it by hand', 'by hand', $to['why'] );
check( '  … with the product to open', false !== strpos( $to['edit_url'], 'post=' . $w['wrasse'] ) );
$to = $sh->stock_target( $w['twin'], 0, '2-3' );
check( 'two sizes of the same name: no', ! $to['ok'] );
check_contains( '  … says which', 'more than one', $to['why'] );
$to = $sh->stock_target( $w['tang'], 0, null );
check( 'a fish with sizes and a line without one: no', ! $to['ok'] );
$to = $sh->stock_target( $w['tang'], 0, '5-6' );
check( 'a size the fish does not have: no', ! $to['ok'] );
$to = $sh->stock_target( 0, 0, null );
check( 'no product at all: no', ! $to['ok'] );
check_contains( '  … "not linked to a shop product"', 'Not linked to a shop product', $to['why'] );
$to = $sh->stock_target( 987654, 0, null );
check( 'a product that is gone: no', ! $to['ok'] );
$to = $sh->stock_target( $w['tang'], $w['hawk_m'], '3-4' );
check( 'a variation of ANOTHER product on the line is not trusted', ! $to['ok'] || $to['id'] !== $w['hawk_m'] );

/* ================================================================== */
echo "\n2. The dialog's lines: the tick, and why not\n";
/* ================================================================== */

$ask = Relist::ask( $t['store'], $t['shop'], $t['tanks'], $t['id'] );
check( 'it asks', ! empty( $ask['ask'] ), fh_test_export( $ask ) );
$rows = rows_by_name( $ask );
check_same( 'only fish lines are listed (no credit, no note)', 12, count( $rows ) );

$r = $rows['Test Clown Tang 2-3"'];
check_same( 'a fish still here, nobody else holds it, the shop at 0: ticked, 1 back', array( true, true, 1 ), array( $r['ticked'], $r['can_tick'], $r['back'] ) );
check_same( '  … its tank and size are shown', array( 12, '2-3"' ), array( $r['tank'], $r['size'] ) );
check_same( 'the Coral Goby: ticked', true, $rows['Test Coral Goby']['ticked'] );
check_same( 'a size counted on its parent: ticked, on the parent', array( true, $w['hawk'] ), array( $rows['Test Hawkfish 3-4"']['ticked'], $rows['Test Hawkfish 3-4"']['target_id'] ) );

$r = $rows['Test Sand Wrasse'];
check_same( 'a product that does not count stock: cannot be ticked', array( false, false ), array( $r['ticked'], $r['can_tick'] ) );
check_contains( '  … says to set it by hand', 'by hand', $r['why'] );
check( '  … with a link to the product', false !== strpos( $r['edit_url'], 'post=' . $w['wrasse'] ) && true === $r['by_hand'] );
check_same( 'two sizes of the same name: cannot be ticked', false, $rows['Test Twin Blenny 2-3"']['can_tick'] );

// One of the two Fire Gobies died (the group has 1 alive).
$r = $rows['Test Fire Goby'];
check_same( '"1 of these died": unticked, 1 can still go back', array( false, true, 1 ), array( $r['ticked'], $r['can_tick'], $r['back'] ) );
check_contains( '  … "1 of these died"', '1 of these died', $r['why'] );

$r = $rows['Test Lemon Damsel'];
check_same( 'held for another invoice: unticked, nothing to put back', array( false, false, 0 ), array( $r['ticked'], $r['can_tick'], $r['back'] ) );
check_contains( '  … "held for another invoice"', 'held for another invoice', $r['why'] );
check_contains( '  … and whose', 'Otherone', $r['why'] );
check_same( '  … no "set it by hand" link: the stock is right as it is', false, $r['by_hand'] );

$r = $rows['Test Royal Dottyback'];
check_same( 'the shop already counts it: unticked', array( false, 0 ), array( $r['ticked'], $r['back'] ) );
check_contains( '  … "already for sale"', 'lready for sale', $r['why'] );

$r = $rows['Test Pearl Jawfish'];
check_same( 'reserved for an order: unticked', array( false, 0 ), array( $r['ticked'], $r['back'] ) );
check_contains( '  … says so', 'reserved for an order', $r['why'] );

$r = $rows['Test Yellow Tang'];
check_same( 'a line that takes from shop stock when paid: never taken, already for sale', array( false, false ), array( $r['ticked'], $r['can_tick'] ) );
check_contains( '  … says so', 'lready for sale', $r['why'] );

$r = $rows['Test Blue Chromis'];
check_same( 'not from a tank: can be ticked, not ticked by default, all 2', array( false, true, 2 ), array( $r['ticked'], $r['can_tick'], $r['back'] ) );
check_contains( '  … says it cannot be checked', 'cannot be checked', $r['why'] );

$r = $rows['Test Mystery Fish'];
check_same( 'a typed fish: cannot be ticked', false, $r['can_tick'] );
check_contains( '  … not linked to a shop product', 'Not linked to a shop product', $r['why'] );

$defaults = Relist::default_ids( $ask );
check_same( 'the default ticks: Clown Tang, Coral Goby, Hawkfish', 3, count( $defaults ) );

// Systems switched off: nothing can be checked, nothing ticked by default.
$t['tanks']->on = false;
$off            = rows_by_name( Relist::ask( $t['store'], $t['shop'], $t['tanks'], $t['id'] ) );
check_same( 'Systems off: the Clown Tang can be ticked but is not', array( false, true ), array( $off['Test Clown Tang 2-3"']['ticked'], $off['Test Clown Tang 2-3"']['can_tick'] ) );
check_contains( '  … says the tanks cannot be checked', 'Systems is switched off', $off['Test Clown Tang 2-3"']['why'] );
$t['tanks']->on = true;

/* ================================================================== */
echo "\n3. \"Reserve sold fish…\" on and off\n";
/* ================================================================== */

$t['tanks']->reserving = false;
$ask_off               = Relist::ask( $t['store'], $t['shop'], $t['tanks'], $t['id'] );
$rows                  = rows_by_name( $ask_off );
check_same( 'off: an order\'s fish are not known, so the Jawfish can be ticked (1) — but nothing is ticked for you', array( false, true, 1 ), array( $rows['Test Pearl Jawfish']['ticked'], $rows['Test Pearl Jawfish']['can_tick'], $rows['Test Pearl Jawfish']['back'] ) );
check_contains( 'off: the dialog says so, and what to do', 'check the tank, then tick a fish yourself', $ask_off['notes'] );
check_same( 'off: another invoice still holds its fish (the Invoices section knows)', 0, $rows['Test Lemon Damsel']['back'] );
$t['tanks']->reserving = true;
$ask_on                = Relist::ask( $t['store'], $t['shop'], $t['tanks'], $t['id'] );
check( 'on: no such note', false === strpos( implode( ' ', $ask_on['notes'] ), 'check the tank' ) );

/* ================================================================== */
echo "\n4. Two lines on one stock share what the shop is short of\n";
/* ================================================================== */

$plan = Relist::plan(
	array(
		array( 'id' => 1, 'kind' => 'fish', 'name' => 'A', 'qty' => 1, 'stay_id' => 5, 'size_label' => null, 'take_stock' => false ),
		array( 'id' => 2, 'kind' => 'fish', 'name' => 'B', 'qty' => 1, 'stay_id' => 6, 'size_label' => null, 'take_stock' => false ),
	),
	array(
		'tanks'     => true,
		'reserving' => true,
		'paid'      => false,
		'lines'     => array(
			1 => array( 'target' => array( 'ok' => true, 'id' => 70, 'label' => 'X', 'stock' => 1, 'why' => '', 'edit_url' => '' ), 'stay' => array( 'id' => 5, 'alive' => 1, 'open' => true, 'tank' => 1, 'orders' => 0, 'invoices' => 0, 'who' => '' ) ),
			2 => array( 'target' => array( 'ok' => true, 'id' => 70, 'label' => 'X', 'stock' => 1, 'why' => '', 'edit_url' => '' ), 'stay' => array( 'id' => 6, 'alive' => 1, 'open' => true, 'tank' => 2, 'orders' => 0, 'invoices' => 0, 'who' => '' ) ),
		),
		'free'      => array( 70 => 2 ),
	),
	array()
);
check_same( 'shop 1, tanks 2 free: the first goes back', array( 1, true ), array( $plan['rows'][0]['back'], $plan['rows'][0]['ticked'] ) );
check_same( '  … the second is already for sale', array( 0, false ), array( $plan['rows'][1]['back'], $plan['rows'][1]['ticked'] ) );

/* ================================================================== */
echo "\n5. Put back: only ticked lines, the right stock, notes, never twice\n";
/* ================================================================== */

$t     = fresh();
$w     = $t['w'];
$tang  = line_id( $t['store'], $t['id'], 'Test Clown Tang 2-3"' );
$goby  = line_id( $t['store'], $t['id'], 'Test Coral Goby' );
$hawk  = line_id( $t['store'], $t['id'], 'Test Hawkfish 3-4"' );
$damsl = line_id( $t['store'], $t['id'], 'Test Lemon Damsel' );
$wrass = line_id( $t['store'], $t['id'], 'Test Sand Wrasse' );
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash'; // Cancelled: only then can its fish go back.

$put = Relist::put_back( $t['store'], $t['shop'], $t['tanks'], $t['id'], array( $tang, $hawk, $damsl, $wrass ), USER );
check( 'put back answers ok', ! empty( $put['ok'] ), fh_test_export( $put ) );
check_same( 'the Clown Tang 2-3" size: 0 → 1', 1, stock_of( $w['tang_s'] ) );
check_same( 'the other size is not touched', 2, stock_of( $w['tang_m'] ) );
check_same( 'the Hawkfish parent: 0 → 1', 1, stock_of( $w['hawk'] ) );
check_same( 'the Coral Goby (not ticked) is not touched', 0, stock_of( $w['goby'] ) );
check_same( 'a ticked line held for another invoice is not raised', 0, stock_of( $w['damsel'] ) );
check_same( 'WooCommerce\'s own stock function, twice, increase', array( array( $w['tang_s'], 1, 'increase' ), array( $w['hawk'], 1, 'increase' ) ), $GLOBALS['fh_wc']['stock_calls'] );
check_same( 'the size is in stock again (its stock status follows)', 'instock', $GLOBALS['fh_wc']['products'][ $w['tang_s'] ]['data']['stock_status'] );
check_contains( 'the answer names what went back', 'Test Clown Tang 2-3"', $put['message'] );
$entry = Relist::entry( $t['id'] );
check_contains( 'a note on the invoice', 'Put back for sale', fh_test_export( $entry['log'] ) );
$notes = get_post_meta( $w['tang'], Relist::PRODUCT_NOTES_META, true );
check_contains( 'a short note staff can see on the product', 'Stock +1 from cancelled invoice', fh_test_export( $notes ) );
check_contains( '  … on the parent of the size, naming the size', '2-3', fh_test_export( $notes ) );

$again = Relist::put_back( $t['store'], $t['shop'], $t['tanks'], $t['id'], array( $tang, $hawk ), USER );
check_same( 'the same lines again: nothing is added twice', 1, stock_of( $w['tang_s'] ) );
check_same( '  … no stock call', 2, count( $GLOBALS['fh_wc']['stock_calls'] ) );
check_contains( '  … and it says so', 'already', strtolower( $again['message'] ) );
$rows = rows_by_name( Relist::ask( $t['store'], $t['shop'], $t['tanks'], $t['id'] ) );
check_same( 'the dialog shows the line as done, not tickable', array( true, false ), array( $rows['Test Clown Tang 2-3"']['done'], $rows['Test Clown Tang 2-3"']['can_tick'] ) );

/* ================================================================== */
echo "\n6. Every cancel route\n";
/* ================================================================== */

// (a) The Trash in the Invoices section, with the dialog's answer.
$t = fresh();
$w = $t['w'];
answer_request( $t['id'], 'put', Relist::default_ids( Relist::ask( $t['store'], $t['shop'], $t['tanks'], $t['id'] ) ) );
$_POST = array(
	'nonce' => wp_create_nonce( Admin::NONCE ),
	'id'    => (string) $t['id'],
) + $_REQUEST;
$_REQUEST += $_POST;
try {
	( new Admin() )->ajax_trash();
	$reply = null;
} catch ( Fh_Test_Json $e ) {
	$reply = $e;
}
check( '(a) Trash here: ok', $reply && $reply->success, fh_test_export( $reply ? $reply->data : null ) );
check_same( '(a) the product is in the Trash', 'trash', $GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] );
check_same( '(a) the ticked fish are back for sale (3 lines)', array( 1, 1, 1 ), array( stock_of( $w['tang_s'] ), stock_of( $w['goby'] ), stock_of( $w['hawk'] ) ) );
check_contains( '(a) the reply says so', 'Put back for sale', $reply ? $reply->data['message'] : '' );
check_same( '(a) nothing is left to ask', array(), Relist::pending() );

// (a2) The Trash here, "Leave the shop stock as it is".
$t = fresh();
answer_request( $t['id'], 'leave', array() );
$_POST    = array(
	'nonce' => wp_create_nonce( Admin::NONCE ),
	'id'    => (string) $t['id'],
) + $_REQUEST;
$_REQUEST += $_POST;
try {
	( new Admin() )->ajax_trash();
} catch ( Fh_Test_Json $e ) {
	unset( $e );
}
check_same( '(a2) leave: no stock call', array(), $GLOBALS['fh_wc']['stock_calls'] );
check_same( '(a2) leave: nothing to ask later', array(), Relist::pending() );
check_contains( '(a2) leave: the invoice says so', 'left as it is', fh_test_export( Relist::entry( $t['id'] )['log'] ) );

// (b) Withdraw a draft, with the dialog's answer.
$t     = fresh();
$w     = $t['w'];
// (The first customer's invoice, which holds the Coral Goby too, is already gone.)
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
$draft = $t['publisher']->save_draft( invoice_form( $w, 'Drafty', array( tank_line( 'Test Coral Goby', 12, $w['goby'] ) ) ), USER );
check( '(b) setup: a draft', ! empty( $draft['ok'] ), fh_test_export( $draft ) );
$did   = (int) $draft['id'];
answer_request( $did, 'put', array( line_id( $t['store'], $did, 'Test Coral Goby' ) ) );
$_POST     = array(
	'nonce' => wp_create_nonce( Admin::NONCE ),
	'id'    => (string) $did,
) + $_REQUEST;
$_REQUEST += $_POST;
try {
	( new Admin() )->ajax_discard();
} catch ( Fh_Test_Json $e ) {
	$reply = $e;
}
check( '(b) withdraw: ok', $reply->success, fh_test_export( $reply->data ) );
check_same( '(b) withdraw + put back: the Coral Goby is back for sale', 1, stock_of( $w['goby'] ) );

// (c) The Trash link on the product screen / in the list, with the dialog's answer in the link.
$t = fresh();
$w = $t['w'];
answer_request( $t['id'], 'put', array( line_id( $t['store'], $t['id'], 'Test Coral Goby' ) ) );
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
Relist_Site::on_trashed( $t['product'] );
check_same( '(c) product screen Trash + answer: the Coral Goby is back', 1, stock_of( $w['goby'] ) );
check_same( '(c) only the ticked line', 0, stock_of( $w['tang_s'] ) );
check_same( '(c) nothing left to ask', array(), Relist::pending() );
check_contains( '(c) the next page says what was done', 'Put back for sale', fh_test_export( get_transient( Relist_Site::DONE_TRANSIENT . USER ) ) );

// (d) Bulk Trash / no dialog: nothing changes, the question waits.
$t = fresh();
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
Relist_Site::on_trashed( $t['product'] );
check_same( '(d) no answer: no stock call', array(), $GLOBALS['fh_wc']['stock_calls'] );
check_same( '(d) the question waits', array( $t['id'] => 'ask' ), Relist::pending() );
ob_start();
Relist_Site::notices();
$html = (string) ob_get_clean();
check_contains( '(d) the notice: "was cancelled. Put its 3 fish back for sale?"', 'was cancelled. Put its 3 fish back for sale?', $html );
check_contains( '(d) the notice has "Yes, list them"', 'Yes, list them', $html );
check_contains( '(d) the notice has "No"', '>No<', $html );
check_contains( '(d) the notice carries the invoice\'s nonce', wp_create_nonce( Relist::nonce_action( $t['id'] ) ), $html );
ob_start();
Relist_Site::notices();
check_contains( '(d) it stays until answered', 'Yes, list them', (string) ob_get_clean() );

// (e) A forged answer (bad nonce): nothing changes, the question waits.
$t = fresh();
answer_request( $t['id'], 'put', array( line_id( $t['store'], $t['id'], 'Test Coral Goby' ) ), 'nonce-forged' );
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
Relist_Site::on_trashed( $t['product'] );
check_same( '(e) bad nonce: no stock call', array(), $GLOBALS['fh_wc']['stock_calls'] );
check_same( '(e) bad nonce: the question waits', array( $t['id'] => 'ask' ), Relist::pending() );

// (f) Someone who may not manage the shop: nothing changes.
$t = fresh();
answer_request( $t['id'], 'put', array( line_id( $t['store'], $t['id'], 'Test Coral Goby' ) ) );
$GLOBALS['fh_current_user'] = OTHER;
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
Relist_Site::on_trashed( $t['product'] );
check_same( '(f) no capability: no stock call', array(), $GLOBALS['fh_wc']['stock_calls'] );
check_same( '(f) no capability: the question waits for someone who may', array( $t['id'] => 'ask' ), Relist::pending() );
ob_start();
Relist_Site::notices();
check_same( '(f) …and is not shown to them', '', trim( (string) ob_get_clean() ) );
$GLOBALS['fh_current_user'] = USER;

// (g) Delete permanently.
$t = fresh();
Relist_Site::on_before_delete( $t['product'] );
check_same( '(g) delete permanently: the question waits', array( $t['id'] => 'ask' ), Relist::pending() );
check_same( '(g) no stock call', array(), $GLOBALS['fh_wc']['stock_calls'] );

// (h) A paid invoice trashed by hand is never asked about: its order holds the fish.
$t = fresh();
$t['store']->save_invoice( $t['id'], array( 'state' => 'paid', 'order_id' => 4200 ), null, null, 0 );
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
Relist_Site::on_trashed( $t['product'] );
check_same( '(h) paid: not asked', array(), Relist::pending() );
check( '(h) paid: the dialog would not ask either', empty( Relist::ask( $t['store'], $t['shop'], $t['tanks'], $t['id'] )['ask'] ) );

// (i) A product that is not an invoice built here: nothing.
$t = fresh();
Relist_Site::on_trashed( $t['w']['goby'] );
check_same( '(i) a fish product trashed: not asked', array(), Relist::pending() );

// (j) Already answered: Delete permanently after a Trash that was answered asks nothing more.
$t = fresh();
answer_request( $t['id'], 'leave', array() );
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
Relist_Site::on_trashed( $t['product'] );
$_REQUEST = array();
Relist_Site::forget();
Relist_Site::on_before_delete( $t['product'] );
check_same( '(j) answered at the Trash, then deleted: not asked again', array(), Relist::pending() );

/* ================================================================== */
echo "\n7. The notice's buttons\n";
/* ================================================================== */

$t = fresh();
$w = $t['w'];
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
Relist_Site::on_trashed( $t['product'] );
$bad = Relist_Site::answer( array( 'invoice' => $t['id'], 'do' => 'put', '_wpnonce' => 'nonce-forged' ), USER );
check( 'a forged notice answer is refused', empty( $bad['ok'] ) );
$GLOBALS['fh_current_user'] = OTHER;
$no_cap                     = Relist_Site::answer( array( 'invoice' => $t['id'], 'do' => 'put', '_wpnonce' => wp_create_nonce( Relist::nonce_action( $t['id'] ) ) ), OTHER );
check( 'no capability: refused', empty( $no_cap['ok'] ) );
$GLOBALS['fh_current_user'] = USER;
check_same( '  … nothing changed', array(), $GLOBALS['fh_wc']['stock_calls'] );

$yes = Relist_Site::answer( array( 'invoice' => $t['id'], 'do' => 'put', '_wpnonce' => wp_create_nonce( Relist::nonce_action( $t['id'] ) ) ), USER );
check( '"Yes, list them": ok', ! empty( $yes['ok'] ), fh_test_export( $yes ) );
check_same( '  … the lines ticked by default go back', array( 1, 1, 1 ), array( stock_of( $w['tang_s'] ), stock_of( $w['goby'] ), stock_of( $w['hawk'] ) ) );
check_same( '  … nothing else', array( 0, 0 ), array( stock_of( $w['damsel'] ), stock_of( $w['chromis'] ) ) );
check_same( '  … the notice is gone', array(), Relist::pending() );
$yes2 = Relist_Site::answer( array( 'invoice' => $t['id'], 'do' => 'put', '_wpnonce' => wp_create_nonce( Relist::nonce_action( $t['id'] ) ) ), USER );
check_same( 'a second "Yes" (two tabs) adds nothing', 3, count( $GLOBALS['fh_wc']['stock_calls'] ) );

$t = fresh();
delete_for_good( $t );
$no = Relist_Site::answer( array( 'invoice' => $t['id'], 'do' => 'leave', '_wpnonce' => wp_create_nonce( Relist::nonce_action( $t['id'] ) ) ), USER );
check( '"No": ok', ! empty( $no['ok'] ) );
check_same( '  … nothing changed, nothing waits', array( array(), array() ), array( $GLOBALS['fh_wc']['stock_calls'], Relist::pending() ) );

/* ================================================================== */
echo "\n8. Restore from the Trash: take them off sale again\n";
/* ================================================================== */

$t = fresh();
$w = $t['w'];
answer_request( $t['id'], 'put', array( line_id( $t['store'], $t['id'], 'Test Coral Goby' ), line_id( $t['store'], $t['id'], 'Test Clown Tang 2-3"' ) ) );
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
Relist_Site::on_trashed( $t['product'] );
$_REQUEST = array();
check_same( 'setup: 2 fish back for sale', array( 1, 1 ), array( stock_of( $w['goby'] ), stock_of( $w['tang_s'] ) ) );

$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'draft';
Relist_Site::on_untrashed( $t['product'] );
check_same( 'restored: the question waits', array( $t['id'] => 'restore' ), Relist::pending() );
ob_start();
Relist_Site::notices();
$html = (string) ob_get_clean();
check_contains( 'the notice: "Take these 2 fish off sale again for this invoice?"', 'Take these 2 fish off sale again for this invoice?', $html );
check_contains( '  … and says the invoice came back unpublished (its status here)', 'came back unpublished', $html );
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'publish';
ob_start();
Relist_Site::notices();
check_contains( '  … or published again, as WooCommerce restores a product', 'published again', (string) ob_get_clean() );

// Meanwhile the Clown Tang sold in the shop.
$GLOBALS['fh_wc']['products'][ $w['tang_s'] ]['data']['stock_quantity'] = 0;
$take = Relist_Site::answer( array( 'invoice' => $t['id'], 'do' => 'take', '_wpnonce' => wp_create_nonce( Relist::nonce_action( $t['id'] ) ) ), USER );
check( 'take off: ok', ! empty( $take['ok'] ), fh_test_export( $take ) );
check_same( 'the Coral Goby: 1 → 0', 0, stock_of( $w['goby'] ) );
check_same( 'the Clown Tang: never below 0', 0, stock_of( $w['tang_s'] ) );
check_contains( '  … and it says one may have been sold', 'sold', $take['message'] );
check_same( 'one decrease only', array( $w['goby'], 1, 'decrease' ), end( $GLOBALS['fh_wc']['stock_calls'] ) );
check_same( 'nothing waits', array(), Relist::pending() );
check_contains( 'a note on the product', 'Stock -1', fh_test_export( get_post_meta( $w['goby'], Relist::PRODUCT_NOTES_META, true ) ) );

// Trashed again: the lines taken off can go back again.
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
Relist_Site::on_trashed( $t['product'] );
$rows = rows_by_name( Relist::ask( $t['store'], $t['shop'], $t['tanks'], $t['id'] ) );
check_same( 'trashed again: the Coral Goby can go back again', array( false, true ), array( $rows['Test Coral Goby']['done'], $rows['Test Coral Goby']['ticked'] ) );

// Restored with nothing put back: nothing to ask.
$t = fresh();
answer_request( $t['id'], 'leave', array() );
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
Relist_Site::on_trashed( $t['product'] );
$_REQUEST = array();
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'draft';
Relist_Site::on_untrashed( $t['product'] );
check_same( 'restored, nothing was put back: not asked', array(), Relist::pending() );

// "No, leave the stock" on the restore notice.
$t = fresh();
answer_request( $t['id'], 'put', array( line_id( $t['store'], $t['id'], 'Test Coral Goby' ) ) );
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
Relist_Site::on_trashed( $t['product'] );
$_REQUEST = array();
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'draft';
Relist_Site::on_untrashed( $t['product'] );
$keep = Relist_Site::answer( array( 'invoice' => $t['id'], 'do' => 'keep', '_wpnonce' => wp_create_nonce( Relist::nonce_action( $t['id'] ) ) ), USER );
check( 'restore, "No": ok', ! empty( $keep['ok'] ) );
check_same( '  … the stock stays', 1, stock_of( $t['w']['goby'] ) );
check_same( '  … nothing waits', array(), Relist::pending() );

/* ================================================================== */
echo "\n9. The AJAX: capability, nonce, the preview\n";
/* ================================================================== */

$t     = fresh();
$_POST = array(
	'nonce' => wp_create_nonce( Admin::NONCE ),
	'id'    => (string) $t['id'],
);
$_REQUEST = $_POST;
try {
	( new Admin() )->ajax_relist_preview();
	$reply = null;
} catch ( Fh_Test_Json $e ) {
	$reply = $e;
}
check( 'the preview answers', $reply && $reply->success, fh_test_export( $reply ? $reply->data : null ) );
check_same( '  … with 12 lines', 12, $reply ? count( $reply->data['rows'] ) : 0 );
check_same( '  … and the invoice\'s own nonce', wp_create_nonce( Relist::nonce_action( $t['id'] ) ), $reply ? $reply->data['nonce'] : '' );

$_POST['product'] = (string) $t['product'];
unset( $_POST['id'] );
$_REQUEST = $_POST;
try {
	( new Admin() )->ajax_relist_preview();
} catch ( Fh_Test_Json $e ) {
	$reply = $e;
}
check_same( 'the preview by product (the product screens)', $t['id'], $reply->data['invoice_id'] ?? 0 );

$_POST['product'] = (string) $t['w']['goby'];
$_REQUEST         = $_POST;
try {
	( new Admin() )->ajax_relist_preview();
} catch ( Fh_Test_Json $e ) {
	$reply = $e;
}
check_same( 'a product that is not an invoice: nothing to ask', false, $reply->data['ask'] ?? null );

$GLOBALS['fh_current_user'] = OTHER;
try {
	( new Admin() )->ajax_relist_preview();
} catch ( Fh_Test_Json $e ) {
	$reply = $e;
}
check_same( 'no capability: 403', array( false, 403 ), array( $reply->success, $reply->status ) );
$GLOBALS['fh_current_user'] = USER;
$_POST['nonce']             = 'nonce-forged';
$_REQUEST                   = $_POST;
try {
	( new Admin() )->ajax_relist_preview();
} catch ( Fh_Test_Json $e ) {
	$reply = $e;
}
check_same( 'bad nonce: 403', array( false, 403 ), array( $reply->success, $reply->status ) );

// The "choose line by line" answer on a cancelled invoice (the invoice's page).
$t = fresh();
delete_for_good( $t );
$_POST    = array(
	'nonce'           => wp_create_nonce( Admin::NONCE ),
	'id'              => (string) $t['id'],
	'fh_relist'       => 'put',
	'fh_relist_lines' => (string) line_id( $t['store'], $t['id'], 'Test Blue Chromis' ),
	'fh_relist_nonce' => wp_create_nonce( Relist::nonce_action( $t['id'] ) ),
);
$_REQUEST = $_POST;
try {
	( new Admin() )->ajax_relist();
} catch ( Fh_Test_Json $e ) {
	$reply = $e;
}
check( 'line by line: ok', $reply->success, fh_test_export( $reply->data ) );
check_same( '  … the Blue Chromis (ticked by hand): 0 → 2', 2, stock_of( $t['w']['chromis'] ) );
check_same( '  … nothing waits', array(), Relist::pending() );

/* ================================================================== */
echo "\n10. The Today line\n";
/* ================================================================== */

$t = fresh();
check_same( 'nothing waits: no line', array(), Relist_Site::today_filter( array() ) );
delete_for_good( $t );
$lines = Relist_Site::today_filter( array( array( 'key' => 'other', 'text' => 'x' ) ) );
check_same( 'one waits: a line, the others kept', 2, count( $lines ) );
check_contains( '  … in plain words', 'Invoices: 1 cancelled — say whether its fish go back on sale', $lines[1]['text'] ?? '' );
$GLOBALS['fh_current_user'] = OTHER;
check_same( 'not for someone who may not manage the shop', 0, count( Relist_Site::today_filter( array() ) ) );
$GLOBALS['fh_current_user'] = USER;

/* ================================================================== */
echo "\n11. Review fixes: a stale answer changes nothing, fish in quarantine never go on sale, nothing waits for ever\n";
/* ================================================================== */

function nonce_of( $id ) {
	return wp_create_nonce( Relist::nonce_action( $id ) );
}
function ajax_answer( $id, $choice, $lines = '' ) {
	$_POST    = array(
		'nonce'           => wp_create_nonce( Admin::NONCE ),
		'id'              => (string) $id,
		'fh_relist'       => $choice,
		'fh_relist_lines' => (string) $lines,
		'fh_relist_nonce' => nonce_of( $id ),
	);
	$_REQUEST = $_POST;
	try {
		( new Admin() )->ajax_relist();
	} catch ( Fh_Test_Json $e ) {
		return $e;
	}
	return null;
}

// F1. An old "Yes, list them" on an invoice restored since: refused, nothing changes, the next cancel asks again.
$t = fresh();
$w = $t['w'];
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
Relist_Site::on_trashed( $t['product'] );
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'publish';
Relist_Site::on_untrashed( $t['product'] );
$stale = Relist_Site::answer( array( 'invoice' => $t['id'], 'do' => 'put', '_wpnonce' => nonce_of( $t['id'] ) ), USER );
check( 'F1: an old "Yes, list them" on an invoice restored since is refused', empty( $stale['ok'] ), fh_test_export( $stale ) );
check_contains( '… in words that say what happened and what to do', 'was restored (or cancelled again) since this page opened. Nothing was changed: reload the page.', (string) $stale['message'] );
check_same( '… no stock call', array(), $GLOBALS['fh_wc']['stock_calls'] );
$reply = ajax_answer( $t['id'], 'put', (string) line_id( $t['store'], $t['id'], 'Test Coral Goby' ) );
check_same( '… the invoice page\'s answer (AJAX) is refused too, nothing changed', array( false, array() ), array( $reply ? $reply->success : null, $GLOBALS['fh_wc']['stock_calls'] ) );
$old_no = Relist_Site::answer( array( 'invoice' => $t['id'], 'do' => 'leave', '_wpnonce' => nonce_of( $t['id'] ) ), USER );
check( '… an old "No" is refused as well: it never marks a live invoice answered', empty( $old_no['ok'] ) && 'answered' !== Relist::entry( $t['id'] )['state'] );
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
$_REQUEST = array();
$_POST    = array();
Relist_Site::forget();
Relist_Site::on_trashed( $t['product'] );
check_same( '… cancelled again: the question is asked again', array( $t['id'] => 'ask' ), Relist::pending() );
check_same( '… the restored invoice was brought back to published (not left as trashed), so Systems holds its fish', 'published', $GLOBALS['fh_f1_state'] = ( function () use ( $t ) {
	$t['store']->save_invoice( $t['id'], array( 'state' => 'trashed' ), null, null, 0 ); // As the Trash in the Invoices section leaves it.
	$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'publish';
	Relist_Site::on_untrashed( $t['product'] );
	return (string) $t['store']->invoice( $t['id'] )['state'];
} )() );

// F3. An old "Yes, take them off sale" after the invoice was cancelled again: refused.
$t = fresh();
$w = $t['w'];
answer_request( $t['id'], 'put', array( line_id( $t['store'], $t['id'], 'Test Coral Goby' ) ) );
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
Relist_Site::on_trashed( $t['product'] );
$_REQUEST = array();
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'publish';
Relist_Site::on_untrashed( $t['product'] );
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
Relist_Site::forget();
Relist_Site::on_trashed( $t['product'] );
$calls = count( $GLOBALS['fh_wc']['stock_calls'] );
$take  = Relist_Site::answer( array( 'invoice' => $t['id'], 'do' => 'take', '_wpnonce' => nonce_of( $t['id'] ) ), USER );
check( 'F3: an old "take them off sale" on an invoice cancelled again is refused', empty( $take['ok'] ) );
check_same( '… the stock stays (1), the question that waits stays', array( 1, $calls, array( $t['id'] => 'ask' ) ), array( stock_of( $w['goby'] ), count( $GLOBALS['fh_wc']['stock_calls'] ), Relist::pending() ) );
check( '… and no product note says it was restored', false === strpos( fh_test_export( get_post_meta( $w['goby'], Relist::PRODUCT_NOTES_META, true ) ), 'restored' ) );
$keep = Relist_Site::answer( array( 'invoice' => $t['id'], 'do' => 'keep', '_wpnonce' => nonce_of( $t['id'] ) ), USER );
check( '… an old "No, leave the stock" too', empty( $keep['ok'] ) && array( $t['id'] => 'ask' ) === Relist::pending() );

// F2. Fish still in quarantine (a Spa tank) are never ticked, and cannot be: they go on sale once they move to the Clean Room.
$t                            = fresh();
$t['tanks']->groups[1]['where'] = 'spa'; // The Coral Goby's group stands in Spa tank 14.
$rows                         = rows_by_name( Relist::ask( $t['store'], $t['shop'], $t['tanks'], $t['id'] ) );
$goby                         = $rows['Test Coral Goby'] ?? array();
check_same( 'F2: a line in a Spa tank: not ticked, cannot be ticked, nothing goes back', array( false, false, 0 ), array( $goby['ticked'] ?? null, $goby['can_tick'] ?? null, $goby['back'] ?? null ) );
check_same( '… and says why, in the owner\'s rule', 'Still in quarantine (tank 14) — it goes on sale when it moves to the Clean Room.', $goby['why'] ?? '' );
check( '… a line in a Clean Room tank is ticked as before', ! empty( $rows['Test Clown Tang 2-3"']['ticked'] ) );
answer_request( $t['id'], 'put', array( line_id( $t['store'], $t['id'], 'Test Coral Goby' ) ) );
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
Relist_Site::on_trashed( $t['product'] );
check_same( '… sent ticked anyway (a forged page): nothing goes back', 0, stock_of( $t['w']['goby'] ) );

// F2b. Withdrawing a draft ticks nothing: a draft was never sent, its fish most likely never came off sale.
$t     = fresh();
$w     = $t['w'];
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
$draft = $t['publisher']->save_draft( invoice_form( $w, 'Drafty', array( tank_line( 'Test Coral Goby', 12, $w['goby'] ) ) ), USER );
$did   = (int) $draft['id'];
$ask   = Relist::ask( $t['store'], $t['shop'], $t['tanks'], $did );
check_same( 'F2b: a draft: nothing ticked by default (the line can still be ticked)', array( array(), true ), array( Relist::default_ids( $ask ), ! empty( rows_by_name( $ask )['Test Coral Goby']['can_tick'] ) ) );
check_contains( '… and a note says why', 'This draft was never sent', implode( ' ', (array) $ask['notes'] ) );
$_REQUEST = array();
Relist_Site::forget();
$t['publisher']->discard( $did, USER );
Relist_Site::cancelled( $did, 'withdraw', array( $t['store'], $t['shop'], $t['tanks'] ) );
$put = Relist::put_back( $t['store'], $t['shop'], $t['tanks'], $did, array( line_id( $t['store'], $did, 'Test Coral Goby' ) ), USER );
check_contains( 'F9: a withdrawn draft\'s product note names it ("draft #…"), never invoice ""', 'draft #' . $did, fh_test_export( get_post_meta( $w['goby'], Relist::PRODUCT_NOTES_META, true ) ) );
check( '… never an empty name', false === strpos( fh_test_export( get_post_meta( $w['goby'], Relist::PRODUCT_NOTES_META, true ) ), 'invoice \"\"' ) && false === strpos( (string) $put['message'], '""' ) );

// F4. An invoice paid after it was cancelled: nothing waits any more (no notice without buttons, no Today line).
$t = fresh();
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
Relist_Site::on_trashed( $t['product'] );
$t['store']->save_invoice( $t['id'], array( 'state' => 'paid', 'order_id' => 4300 ), null, null, 0 );
ob_start();
Relist_Site::notices();
$html = (string) ob_get_clean();
check_same( 'F4: paid after it was cancelled: no notice at all', '', trim( $html ) );
check_same( '… nothing waits', array(), Relist::pending() );
check_same( '… no Today line', 0, count( Relist_Site::today_filter( array() ) ) );
check_contains( '… its page says why', 'paid after it was cancelled', fh_test_export( Relist::entry( $t['id'] )['log'] ) );

// F5. "Reserve sold fish" off: nothing ticked by default; the notice offers no one-click "Yes".
$t                    = fresh();
$t['tanks']->reserving = false;
$ask                  = Relist::ask( $t['store'], $t['shop'], $t['tanks'], $t['id'] );
check_same( 'F5: Reserve sold fish off: nothing ticked by default', array(), Relist::default_ids( $ask ) );
check( '… the lines can still be ticked one by one', ! empty( rows_by_name( $ask )['Test Coral Goby']['can_tick'] ) );
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
Relist_Site::on_trashed( $t['product'] );
ob_start();
Relist_Site::notices();
$html = (string) ob_get_clean();
check( '… the notice: no "Yes, list them", only "Choose line by line" and leave, with the reason', false === strpos( $html, 'Yes, list them' ) && false !== strpos( $html, 'Choose line by line' ) && false !== strpos( $html, 'Reserve sold fish' ) );

// F6. The restore message after a sale: the stock now, and the invoice is live again.
$t = fresh();
$w = $t['w'];
answer_request( $t['id'], 'put', array( line_id( $t['store'], $t['id'], 'Test Blue Chromis' ) ) );
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
Relist_Site::on_trashed( $t['product'] );
$_REQUEST = array();
check_same( 'F6 setup: 2 Blue Chromis put back', 2, stock_of( $w['chromis'] ) );
$GLOBALS['fh_wc']['products'][ $w['chromis'] ]['data']['stock_quantity'] = 1; // One sold meanwhile.
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status']      = 'publish';
Relist_Site::on_untrashed( $t['product'] );
$take = Relist_Site::answer( array( 'invoice' => $t['id'], 'do' => 'take', '_wpnonce' => nonce_of( $t['id'] ) ), USER );
check_contains( 'F6: after a sale: 1 taken off, and the stock as it is now (0), never the 1 it was before', '1 Test Blue Chromis was no longer in the shop\'s stock (now 0)', (string) $take['message'] );
check_contains( '… and what to do with a live invoice', 'The invoice is live again and still asks for it: check the orders, then edit the invoice or move it to the Trash.', (string) $take['message'] );
check( '… never "before you invoice it again"', false === strpos( (string) $take['message'], 'before you invoice' ) );

// F7. The memory is written under its own lock (two answers at once never lose one).
$t      = fresh();
$before = (int) $t['store']->memory_locks;
Relist::leave( $t['store'], $t['id'], USER, $t['shop'], true );
check( 'F7: writing the memory takes the memory lock (and gives it back)', $t['store']->memory_locks > $before && ! $t['store']->memory_locked );

// F9. Words: "its fish" for one fish, never "these 1 fish".
$t = fresh();
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
$one = $t['publisher']->precheck( invoice_form( $t['w'], 'Solo', array( tank_line( 'Test Coral Goby', 12, $t['w']['goby'] ) ) ), USER, TODAY );
$one = $t['publisher']->publish( $one['id'], $one['token'], array_keys( (array) ( $one['report']['dup_keys'] ?? array() ) ), USER, TODAY );
$GLOBALS['fh_wc']['products'][ (int) $one['product_id'] ]['data']['status'] = 'trash';
Relist_Site::on_trashed( (int) $one['product_id'] );
ob_start();
Relist_Site::notices();
$html = (string) ob_get_clean();
check( 'F9: one fish: "Put its fish back for sale?", never "its 1 fish"', false !== strpos( $html, 'Put its fish back for sale?' ) && false === strpos( $html, 'its 1 fish' ) );

/* ------------------------------------------------------------------ */
echo "\n12. Guards no test covered before\n";

// F1e: a cancel that did not happen (a Trash or a Withdraw refused) leaves no question.
$t = fresh();
check( 'F1e: a live invoice: "cancelled" asks nothing', false === Relist::cancelled( $t['store'], $t['id'], 'trash', $t['shop'] ) && array() === Relist::pending() );
check( '… a delete is asked before its product goes', true === Relist::cancelled( $t['store'], $t['id'], 'delete', $t['shop'] ) );

// R1: the lock.
$t = fresh();
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
Relist_Site::on_trashed( $t['product'] );
$t['store']->lock_relist( $t['id'] );
$busy = Relist::put_back( $t['store'], $t['shop'], $t['tanks'], $t['id'], array( line_id( $t['store'], $t['id'], 'Test Coral Goby' ) ), USER );
$t['store']->unlock_relist( $t['id'] );
check( 'R1: while another window puts back, a second answer is refused and changes nothing', empty( $busy['ok'] ) && array() === $GLOBALS['fh_wc']['stock_calls'] );

// R6: what can go back, not the invoice's number.
$fire = line_id( $t['store'], $t['id'], 'Test Fire Goby' );
Relist::put_back( $t['store'], $t['shop'], $t['tanks'], $t['id'], array( $fire ), USER );
check_same( 'R6: 2 on the invoice, 1 still in the tank: +1', 1, stock_of( $t['w']['fire'] ) );

// R17: the invoice page's answer needs the invoice's own nonce.
$t = fresh();
delete_for_good( $t );
$_POST    = array(
	'nonce'           => wp_create_nonce( Admin::NONCE ),
	'id'              => (string) $t['id'],
	'fh_relist'       => 'put',
	'fh_relist_lines' => (string) line_id( $t['store'], $t['id'], 'Test Blue Chromis' ),
	'fh_relist_nonce' => nonce_of( $t['other'] ),
);
$_REQUEST = $_POST;
try {
	( new Admin() )->ajax_relist();
	$reply = null;
} catch ( Fh_Test_Json $e ) {
	$reply = $e;
}
check_same( 'R17: another invoice\'s nonce: 403, nothing changed', array( false, 403, array() ), array( $reply ? $reply->success : null, $reply ? $reply->status : 0, $GLOBALS['fh_wc']['stock_calls'] ) );

// R18: one answer per invoice and request.
$t = fresh();
answer_request( $t['id'], 'put', array( line_id( $t['store'], $t['id'], 'Test Coral Goby' ) ) );
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
$first  = Relist_Site::cancelled( $t['id'], 'trash' );
$second = Relist_Site::cancelled( $t['id'], 'trash' );
check( 'R18: asked twice in one request (the hook, then the Invoices section): the same answer, applied once', $first === $second && '' !== (string) $first['message'] && 1 === count( $GLOBALS['fh_wc']['stock_calls'] ) );

// R46: an answer on a request whose question was already answered is not applied again.
$_REQUEST = array();
Relist_Site::forget();
answer_request( $t['id'], 'leave', array() );
Relist_Site::on_before_delete( $t['product'] );
check_same( 'R46: answered "put" at the Trash; a "leave" carried by the later Delete is not applied', 'put', Relist::entry( $t['id'] )['answer'] );
$_REQUEST = array();

// R21 / R22: nothing of this for someone who may not manage the shop.
$t = fresh();
update_post_meta( $t['w']['goby'], Relist::PRODUCT_NOTES_META, array( array( 'text' => 'Stock +1 from cancelled invoice "X": Test Coral Goby' ) ) );
$GLOBALS['fh_meta_boxes'] = array();
$GLOBALS['fh_current_user'] = OTHER;
Relist_Site::meta_box( (object) array( 'ID' => $t['w']['goby'] ) );
$GLOBALS['fh_enqueued'] = array();
Relist_Site::enqueue( 'toplevel_page_' . \FisHotel\Misc\Sections\Invoices\Invoices::MENU_SLUG );
check_same( 'R21/R22: no rights: no notes box, no dialog script', array( array(), array() ), array( $GLOBALS['fh_meta_boxes'], $GLOBALS['fh_enqueued'] ) );
$GLOBALS['fh_current_user'] = USER;
Relist_Site::meta_box( (object) array( 'ID' => $t['w']['goby'] ) );
Relist_Site::enqueue( 'toplevel_page_' . \FisHotel\Misc\Sections\Invoices\Invoices::MENU_SLUG );
check( '… the manager gets both', 1 === count( $GLOBALS['fh_meta_boxes'] ) && isset( $GLOBALS['fh_enqueued']['script:fishotel-invoices-relist'] ) );

// R23: a copy of the invoice product (it carries the same mark) is not the invoice.
$t    = fresh();
$copy = fh_wc_product( array( 'name' => 'Copy of the invoice', 'status' => 'trash' ), array( \FisHotel\Misc\Sections\Invoices\Invoices::PRODUCT_MARKER_META => $t['id'] ) );
Relist_Site::on_trashed( $copy );
check_same( 'R23: a copy with the invoice\'s mark trashed: nothing asked', array(), Relist::pending() );
// Deleted for good (the hook runs before it goes, so a live invoice would be asked about): still nothing.
Relist_Site::forget();
Relist_Site::on_before_delete( $copy );
check_same( 'R23: a copy with the invoice\'s mark deleted for good: nothing asked about the live invoice', array( array(), 'publish' ), array( Relist::pending(), $t['shop']->product( $t['product'] )['status'] ) );

// R30: an On-hold order of another invoice and that invoice hold the same fish: counted once.
$t = fresh();
$t['tanks']->groups[6]['alive'] = 2; // The Lemon Damsel: 2 in the tank, 1 held by the other customer's invoice and its On-hold order.
$t['tanks']->counts[17]        = array( 'qty' => 1, 'orders' => array( '4310' ), 'invoice' => 1 );
$rows                          = rows_by_name( Relist::ask( $t['store'], $t['shop'], $t['tanks'], $t['id'] ) );
check_same( 'R30: the one fish nobody else holds goes back (not 0)', 1, $rows['Test Lemon Damsel']['back'] ?? null );

// R31: a fish product in the Trash is not where stock goes back.
$t = fresh();
$GLOBALS['fh_wc']['products'][ $t['w']['goby'] ]['data']['status'] = 'trash';
$rows = rows_by_name( Relist::ask( $t['store'], $t['shop'], $t['tanks'], $t['id'] ) );
check( 'R31: the Coral Goby\'s product is in the Trash: the line cannot be ticked', empty( $rows['Test Coral Goby']['can_tick'] ) && ! empty( $rows['Test Coral Goby']['by_hand'] ) );

// R34: a change of 0 (or less) is never sent to WooCommerce.
$zero = $t['shop']->stock_change( $t['w']['fire'], 0, 'increase' );
check( 'R34: stock_change( 0 ) is refused, no stock call', empty( $zero['ok'] ) && array() === $GLOBALS['fh_wc']['stock_calls'] );

// R41: the memory never forgets an invoice whose fish were put back (else they could go back twice).
$t   = fresh();
$mem = array( 999 => array( 'title' => 'Kept', 'state' => 'answered', 'answer' => 'put', 'at' => 1, 'lines' => array( 5 => array( 'net' => 1, 'target' => 1, 'parent' => 1, 'label' => 'x', 'at' => 1 ) ), 'log' => array() ) );
for ( $i = 0; $i < Relist::MAX_ENTRIES + 1; $i++ ) {
	$mem[ 2000 + $i ] = array( 'title' => 'Old', 'state' => 'answered', 'answer' => 'leave', 'at' => 10 + $i, 'lines' => array(), 'log' => array() );
}
update_option( Relist::OPTION, $mem, false );
Relist::leave( $t['store'], $t['id'], USER, $t['shop'], true );
$after = get_option( Relist::OPTION );
check( 'R41: the oldest entries go first, never one with fish put back', isset( $after[999] ) && count( $after ) <= Relist::MAX_ENTRIES + 1 && ! isset( $after[2000] ) );

// R44: the fish of a closed group never go back.
$t                               = fresh();
$t['tanks']->groups[1]['open'] = false;
$rows                          = rows_by_name( Relist::ask( $t['store'], $t['shop'], $t['tanks'], $t['id'] ) );
check_same( 'R44: a closed group: nothing goes back', array( 0, false ), array( $rows['Test Coral Goby']['back'] ?? null, $rows['Test Coral Goby']['can_tick'] ?? null ) );
check( 'R44: …and it says the fish are no longer in their tank (never "reserved … leave it off sale")', false !== strpos( (string) ( $rows['Test Coral Goby']['why'] ?? '' ), 'None of these are in' ) && false === strpos( (string) ( $rows['Test Coral Goby']['why'] ?? '' ), 'reserved' ), (string) ( $rows['Test Coral Goby']['why'] ?? '' ) );

// R45: the memory is read fresh (another request may have answered).
$GLOBALS['fh_cache_deleted'] = array();
Relist::entry( $t['id'] );
check( 'R45: reading the memory drops its cached copy first', in_array( Relist::OPTION, (array) $GLOBALS['fh_cache_deleted'], true ) );

// R40: a Withdraw that failed applies no answer.
$t = fresh();
answer_request( $t['id'], 'put', array( line_id( $t['store'], $t['id'], 'Test Coral Goby' ) ) );
$_POST    = array(
	'nonce' => wp_create_nonce( Admin::NONCE ),
	'id'    => (string) $t['id'],
) + $_REQUEST;
$_REQUEST += $_POST;
try {
	( new Admin() )->ajax_discard(); // A published invoice is not a draft: refused.
	$reply = null;
} catch ( Fh_Test_Json $e ) {
	$reply = $e;
}
check_same( 'R40: Withdraw refused (not a draft): no stock change, nothing asked', array( array(), array() ), array( $GLOBALS['fh_wc']['stock_calls'], Relist::pending() ) );
$_REQUEST = array();
$_POST    = array();

// R40: a Withdraw refused because the draft was already withdrawn (in another tab, before this change) applies no answer.
$t     = fresh();
$draft = $t['publisher']->save_draft( invoice_form( $t['w'], 'Drafty' ), USER );
$t['publisher']->discard( (int) $draft['id'], USER ); // Withdrawn without the question (no memory of it).
check( 'setup: a draft withdrawn, nothing remembered', 'cancelled' === $t['store']->invoice( (int) $draft['id'] )['state'] && array() === Relist::pending() );
$GLOBALS['fh_wc']['stock_calls'] = array();
answer_request( (int) $draft['id'], 'put', array( line_id( $t['store'], (int) $draft['id'], 'Test Coral Goby' ) ) );
$_POST     = array(
	'nonce' => wp_create_nonce( Admin::NONCE ),
	'id'    => (string) $draft['id'],
) + $_REQUEST;
$_REQUEST += $_POST;
try {
	( new Admin() )->ajax_discard();
	$reply = null;
} catch ( Fh_Test_Json $e ) {
	$reply = $e;
}
check_same( 'R40: the second Withdraw is refused: no stock change, nothing asked, no answer recorded, its message only the refusal', array( false, 'cancelled', array(), array(), '', false ), array( $reply ? (bool) $reply->success : null, $t['store']->invoice( (int) $draft['id'] )['state'], $GLOBALS['fh_wc']['stock_calls'], Relist::pending(), Relist::entry( (int) $draft['id'] )['state'], false !== strpos( (string) ( $reply ? $reply->data['message'] : '' ), 'put back' ) ) );
$_REQUEST = array();
$_POST    = array();

fh_finish();
