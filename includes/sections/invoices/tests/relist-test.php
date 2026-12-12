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
		'where'      => 'clean', // Tanks::group(): a Clean Room tank ('spa' = still in quarantine, '' = not known).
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
	$_GET                            = array( 'page' => 'fishotel-misc-invoices' ); // The Invoices pages (and Today) show the question with its buttons.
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
			1 => array( 'target' => array( 'ok' => true, 'id' => 70, 'label' => 'X', 'stock' => 1, 'why' => '', 'edit_url' => '' ), 'stay' => array( 'id' => 5, 'alive' => 1, 'open' => true, 'tank' => 1, 'where' => 'clean', 'orders' => 0, 'invoices' => 0, 'who' => '' ) ),
			2 => array( 'target' => array( 'ok' => true, 'id' => 70, 'label' => 'X', 'stock' => 1, 'why' => '', 'edit_url' => '' ), 'stay' => array( 'id' => 6, 'alive' => 1, 'open' => true, 'tank' => 2, 'where' => 'clean', 'orders' => 0, 'invoices' => 0, 'who' => '' ) ),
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

// F2. Fish still in quarantine (a Spa tank) are never ticked, and cannot be. Nothing puts them on sale later either: the line says what to do.
$t                            = fresh();
$t['tanks']->groups[1]['where'] = 'spa'; // The Coral Goby's group stands in Spa tank 14.
$rows                         = rows_by_name( Relist::ask( $t['store'], $t['shop'], $t['tanks'], $t['id'] ) );
$goby                         = $rows['Test Coral Goby'] ?? array();
check_same( 'F2: a line in a Spa tank: not ticked, cannot be ticked, nothing goes back', array( false, false, 0 ), array( $goby['ticked'] ?? null, $goby['can_tick'] ?? null, $goby['back'] ?? null ) );
check_same( '… and says why and what to do: nothing puts a fish on sale by itself', 'Still in the Spa (tank 14): not for sale yet, so nothing is put back here. Once it stands in a Clean Room tank, raise the stock on its product yourself — nothing does that for you.', $goby['why'] ?? '' );
$t['tanks']->groups[1]['tank'] = null;
$no_tank                       = rows_by_name( Relist::ask( $t['store'], $t['shop'], $t['tanks'], $t['id'] ) )['Test Coral Goby'] ?? array();
check_same( '… the same when its tank is not known', 'Still in the Spa: not for sale yet, so nothing is put back here. Once it stands in a Clean Room tank, raise the stock on its product yourself — nothing does that for you.', $no_tank['why'] ?? '' );
check( '… and never promises that the fish goes on sale', false === stripos( ( $goby['why'] ?? '' ) . ( $no_tank['why'] ?? '' ), 'goes on sale' ) );
$t['tanks']->groups[1]['tank'] = 14;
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

/* ================================================================== */
echo "\n13. Look-over: the shop is \"short\" only of fish standing in a Clean Room tank, of the same size\n";
/* ================================================================== */

/**
 * One more invoice for one fish, published; the first big invoice is out of the way (in the Trash).
 */
function one_fish_invoice( array $t, array $line ) {
	$c = $t['publisher']->precheck( invoice_form( $t['w'], 'Probe', array( $line ) ), USER, TODAY );
	$d = $t['publisher']->publish( $c['id'], $c['token'], array_keys( (array) ( $c['report']['dup_keys'] ?? array() ) ), USER, TODAY );
	check( 'setup: the one-fish invoice is published', ! empty( $d['ok'] ), fh_test_export( $d ) );
	$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
	$t['store']->save_invoice( $t['id'], array( 'state' => 'trashed' ), null, null, 0 );
	$GLOBALS['fh_wc']['products'][ (int) $d['product_id'] ]['data']['status'] = 'trash';
	delete_option( Relist::OPTION );
	delete_option( Relist::PENDING_OPTION );
	$GLOBALS['fh_wc']['stock_calls'] = array();
	return (int) $d['id'];
}

// (a) One Royal Dottyback in a Clean Room tank, the shop's stock already 1 (it counts that fish).
$t   = fresh();
$w   = $t['w'];
$id  = one_fish_invoice( $t, tank_line( 'Test Royal Dottyback', 18, $w['dotty'] ) );
$row = rows_by_name( Relist::ask( $t['store'], $t['shop'], $t['tanks'], $id ) )['Test Royal Dottyback'];
check_same( 'the shop already counts the one fish in the Clean Room: not ticked, nothing to put back', array( false, 0 ), array( $row['ticked'], $row['back'] ) );
// A new shipment of the same fish arrives: 10 in a Spa tank, in quarantine.
$spa                  = grp( 40, 'Test Royal Dottyback', $w['dotty'], null, 10, 3 );
$spa['where']         = 'spa';
$t['tanks']->groups[] = $spa;
$ask                  = Relist::ask( $t['store'], $t['shop'], $t['tanks'], $id );
$row                  = rows_by_name( $ask )['Test Royal Dottyback'];
check_same( '10 more of the same fish in a Spa tank change nothing: still not ticked, nothing to put back', array( false, false, 0 ), array( $row['ticked'], $row['can_tick'], $row['back'] ) );
check_contains( '… and it still says the shop already counts it', 'Already for sale', $row['why'] );
check_same( '… nothing is ticked for the one click "Yes, list them"', array( 0, array() ), array( $ask['default_fish'], Relist::default_ids( $ask ) ) );
$put = Relist::put_back( $t['store'], $t['shop'], $t['tanks'], $id, array( (int) $row['line_id'] ), USER );
check_same( '… and sent ticked anyway (a forged page), the stock stays 1: no fish is listed twice', array( 1, array() ), array( stock_of( $w['dotty'] ), $GLOBALS['fh_wc']['stock_calls'] ) );
// The same 10 in a tank whose room Systems does not know: not counted either.
$t['tanks']->groups[ count( $t['tanks']->groups ) - 1 ]['where'] = '';
$row = rows_by_name( Relist::ask( $t['store'], $t['shop'], $t['tanks'], $id ) )['Test Royal Dottyback'];
check_same( 'fish in a tank whose room is not known are not counted either', array( false, 0 ), array( $row['ticked'], $row['back'] ) );
// …while a second group that does stand in the Clean Room is counted, as before.
$t['tanks']->groups[ count( $t['tanks']->groups ) - 1 ]['where'] = 'clean';
$row = rows_by_name( Relist::ask( $t['store'], $t['shop'], $t['tanks'], $id ) )['Test Royal Dottyback'];
check_same( 'a second group in a Clean Room tank is counted, as before: the shop is short, the line is ticked', array( true, 1 ), array( $row['ticked'], $row['back'] ) );

// (a2) Two lines of one invoice on the same stock, one from the Clean Room and one from a Spa tank: the Spa line's own
// group does not make the shop "short" for the other line either.
$t                    = fresh();
$w                    = $t['w'];
$spa                  = grp( 46, 'Test Royal Dottyback', $w['dotty'], null, 2, 4 );
$spa['where']         = 'spa';
$t['tanks']->groups[] = $spa;
$c                    = $t['publisher']->precheck( invoice_form( $w, 'Probe', array( tank_line( 'Test Royal Dottyback', 18, $w['dotty'] ), array_merge( tank_line( 'Test Royal Dottyback', 46, $w['dotty'], 2 ), array( 'name' => 'Test Royal Dottyback (new)' ) ) ) ), USER, TODAY );
$d                    = $t['publisher']->publish( $c['id'], $c['token'], array_keys( (array) ( $c['report']['dup_keys'] ?? array() ) ), USER, TODAY );
check( 'setup: an invoice with a Clean Room line and a Spa line of the same fish', ! empty( $d['ok'] ), fh_test_export( $d ) );
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
$t['store']->save_invoice( $t['id'], array( 'state' => 'trashed' ), null, null, 0 );
$GLOBALS['fh_wc']['products'][ (int) $d['product_id'] ]['data']['status'] = 'trash';
$rows = rows_by_name( Relist::ask( $t['store'], $t['shop'], $t['tanks'], (int) $d['id'] ) );
check_same( 'the Clean Room line: the shop (1) already counts it — the invoice\'s own Spa line does not make the shop short', array( false, 0 ), array( $rows['Test Royal Dottyback']['ticked'], $rows['Test Royal Dottyback']['back'] ) );
check_same( 'the Spa line: never ticked, nothing to put back', array( false, false, 0 ), array( $rows['Test Royal Dottyback (new)']['ticked'], $rows['Test Royal Dottyback (new)']['can_tick'], $rows['Test Royal Dottyback (new)']['back'] ) );

// (b) A line that names its size by the shop's size only; its tank group has no size written.
$t                    = fresh();
$w                    = $t['w'];
$t['tanks']->groups[] = grp( 42, 'Test Clown Tang', $w['tang'], null, 1, 30 );
$id                   = one_fish_invoice( $t, tank_line( 'Test Clown Tang small', 42, $w['tang'], 1, null, $w['tang_s'] ) );
$t['tanks']->groups[0]['alive'] = 0; // Group 11 (the other small ones) is empty: the only small tang is the one in group 42.
$t['tanks']->groups[0]['open']  = false;
$GLOBALS['fh_wc']['products'][ $w['tang_s'] ]['data']['stock_quantity'] = 1; // The shop already counts that one small tang.
$row = Relist::ask( $t['store'], $t['shop'], $t['tanks'], $id )['rows'][0];
check_same( 'the shop already counts the one small tang: not ticked', array( false, 0 ), array( $row['ticked'], $row['back'] ) );
$t['tanks']->groups[] = grp( 43, 'Test Clown Tang', $w['tang'], '3-4', 5, 31 ); // Five MEDIUM tangs in another Clean Room tank.
$row                  = Relist::ask( $t['store'], $t['shop'], $t['tanks'], $id )['rows'][0];
check_same( 'five of ANOTHER size in the Clean Room change nothing: not ticked, nothing to put back on the small size', array( false, false, 0, $w['tang_s'] ), array( $row['ticked'], $row['can_tick'], $row['back'], $row['target_id'] ) );
$t['tanks']->groups[] = grp( 44, 'Test Clown Tang', $w['tang'], null, 3, 32 ); // Three more with no size written: which size is not known.
$row                  = Relist::ask( $t['store'], $t['shop'], $t['tanks'], $id )['rows'][0];
check_same( 'a group of the same fish with NO size written is not counted for a size either', array( false, 0 ), array( $row['ticked'], $row['back'] ) );
$t['tanks']->groups[] = grp( 45, 'Test Clown Tang', $w['tang'], '2-3', 2, 33 ); // Two more SMALL ones: the same size.
$row                  = Relist::ask( $t['store'], $t['shop'], $t['tanks'], $id )['rows'][0];
check_same( 'two more of the SAME size are counted: the shop is short, the line is ticked', array( true, 1 ), array( $row['ticked'], $row['back'] ) );

// (c) The line's own group stands in a tank whose room is not known: never ticked, and it says what to do.
$t                              = fresh();
$t['tanks']->groups[1]['where'] = ''; // The Coral Goby's group.
$goby                           = rows_by_name( Relist::ask( $t['store'], $t['shop'], $t['tanks'], $t['id'] ) )['Test Coral Goby'];
check_same( 'own group in a tank of no known room: not ticked, cannot be ticked, nothing goes back', array( false, false, 0 ), array( $goby['ticked'], $goby['can_tick'], $goby['back'] ) );
check_contains( '… it says why', 'Systems does not know which room', $goby['why'] );
check_contains( '… and what to do', 'by hand', $goby['why'] );

/* ================================================================== */
echo "\n14. Look-over: an invoice already in the Trash before this update never asks\n";
/* ================================================================== */

// Trashed before the question existed: in the Trash, nothing remembered. WordPress empties its Trash by itself 30 days later.
$t = fresh();
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
$t['store']->save_invoice( $t['id'], array( 'state' => 'trashed' ), null, null, 0 );
$GLOBALS['fh_current_user'] = 0; // The scheduled clean-up: nobody is logged in.
Relist_Site::on_before_delete( $t['product'] );
unset( $GLOBALS['fh_wc']['products'][ $t['product'] ] );
$GLOBALS['fh_current_user'] = USER;
check_same( 'WordPress empties its Trash: an invoice trashed before this update asks nothing', array(), Relist::pending() );
check_same( '… nothing is remembered as asked', '', Relist::entry( $t['id'] )['state'] );
ob_start();
Relist_Site::notices();
$html = (string) ob_get_clean();
check_same( '… no notice on the Invoices page', '', trim( $html ) );
check_same( '… no line on Today', array(), Relist_Site::today_filter( array() ) );

// The same when its stored state never caught up (trashed on the Products page: still "published" in the store).
$t = fresh();
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
Relist_Site::on_before_delete( $t['product'] );
check_same( 'in the Trash, stored state not caught up, emptied by hand: asks nothing', array(), Relist::pending() );

// Trashed AFTER the update: asked that day; emptying the Trash later neither asks again nor drops the question.
$t = fresh();
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
Relist_Site::on_trashed( $t['product'] );
check_same( 'trashed now: the question waits', array( $t['id'] => 'ask' ), Relist::pending() );
Relist_Site::forget();
Relist_Site::on_before_delete( $t['product'] );
unset( $GLOBALS['fh_wc']['products'][ $t['product'] ] );
check_same( '… the Trash emptied later: the same question still waits, once', array( $t['id'] => 'ask' ), Relist::pending() );

// A live invoice deleted for good in one go (no Trash first) was live just before: it asks.
$t = fresh();
delete_for_good( $t );
check_same( 'a live invoice deleted for good in one go: asked', array( $t['id'] => 'ask' ), Relist::pending() );

/* ================================================================== */
echo "\n15. Look-over: the question with its buttons only on the Invoices pages and on Today\n";
/* ================================================================== */

function notice_html( $page ) {
	$_GET = null === $page ? array() : array( 'page' => $page );
	ob_start();
	Relist_Site::notices();
	$html = (string) ob_get_clean();
	$_GET = array( 'page' => 'fishotel-misc-invoices' );
	return $html;
}

$t = fresh();
$w = $t['w'];
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
Relist_Site::on_trashed( $t['product'] ); // Cancelled outside the Invoices page (the Products list), no answer with it.

$full = notice_html( 'fishotel-misc-invoices' );
check( 'on an Invoices page: the full question with "Yes, list them" and "No"', false !== strpos( $full, 'Put its 3 fish back for sale?' ) && false !== strpos( $full, 'value="put"' ) && false !== strpos( $full, 'value="leave"' ) );
$today_html = notice_html( 'fishotel-misc-today' );
check( 'on Today: the full question with its buttons', false !== strpos( $today_html, 'value="put"' ) && false !== strpos( $today_html, 'value="leave"' ) );
check( 'Today\'s page is still called fishotel-misc-today', false !== strpos( (string) file_get_contents( dirname( __DIR__, 2 ) . '/today/class-today.php' ), "const MENU_SLUG = 'fishotel-misc-today';" ) );

foreach ( array( 'fishotel-misc-clean-room', 'fishotel-misc-shop-app', 'wc-orders', null ) as $page ) {
	$quiet = notice_html( $page );
	$name  = null === $page ? 'a page with no page name (the Dashboard, Products, an order)' : $page;
	check( $name . ': no form, no button — nothing here can change the shop\'s stock', false === stripos( $quiet, '<form' ) && false === stripos( $quiet, '<button' ) && false === stripos( $quiet, 'type="submit"' ) && false === strpos( $quiet, '_wpnonce' ), $quiet );
	check_same( $name . ': one quiet line', 1, substr_count( $quiet, 'class="notice ' ) );
	check_contains( $name . ': it says one invoice waits, in plain words', '1 cancelled invoice is waiting for your answer', $quiet );
	check( $name . ': and links to the Invoices page', false !== strpos( str_replace( '&#038;', '&', $quiet ), 'href="' . Admin::page_url( 'list' ) . '"' ), $quiet );
	check( $name . ': it does not use the word the owner banned', false === stripos( $quiet, 'releas' ) );
}

// Three wait: still ONE quiet line elsewhere.
$more = array();
foreach ( array( 'Second', 'Third' ) as $handle ) {
	$c = $t['publisher']->precheck( invoice_form( $w, $handle, array( tank_line( 'Test Pearl Jawfish', 19, $w['jaw'] ) ) ), USER, TODAY );
	$d = $t['publisher']->publish( $c['id'], $c['token'], array_keys( (array) ( $c['report']['dup_keys'] ?? array() ) ), USER, TODAY );
	$GLOBALS['fh_wc']['products'][ (int) $d['product_id'] ]['data']['status'] = 'trash';
	Relist_Site::on_trashed( (int) $d['product_id'] );
	$more[] = (int) $d['id'];
}
check_same( 'setup: three invoices wait', 3, count( Relist::pending() ) );
$quiet = notice_html( 'fishotel-misc-clean-room' );
check_same( 'three wait: still one quiet line on other pages', 1, substr_count( $quiet, 'class="notice ' ) );
check_contains( '… that counts them', '3 cancelled invoices are waiting for your answer', $quiet );
check( '… and has no button', false === stripos( $quiet, '<button' ) && false === stripos( $quiet, '<form' ) );
check_same( 'on the Invoices page all three are asked, each with its own buttons', 3, substr_count( notice_html( 'fishotel-misc-invoices' ), '<form' ) );

// The Today line no longer says "on top of every admin page".
$line = Relist_Site::today_filter( array() );
check( 'the Today line says where to answer (not "every admin page")', isset( $line[0]['detail'] ) && false === strpos( $line[0]['detail'], 'every admin page' ) && false !== strpos( $line[0]['detail'], 'Invoices' ), fh_test_export( $line ) );
// The same line is on the Shop App's Today screen, where no question sits at the top: it points to where the answer
// is everywhere — the invoice the line opens, or the Invoices page — never "the top of this page".
check( 'the Today line never sends the reader to "the top of this page" (the app shows the line without the question)', isset( $line[0]['detail'] ) && false === stripos( $line[0]['detail'], 'this page' ) && false === stripos( $line[0]['detail'], 'top of' ) && false !== strpos( $line[0]['detail'], 'open it to answer' ), fh_test_export( $line ) );

/* ================================================================== */
echo "\n16. Look-over: after \"Yes, list them\" an Undo puts the stock back exactly\n";
/* ================================================================== */

function notice_post( $id, $do ) {
	return Relist_Site::answer( array( 'invoice' => $id, 'do' => $do, '_wpnonce' => wp_create_nonce( Relist::nonce_action( $id ) ) ), USER );
}

$t = fresh();
$w = $t['w'];
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
Relist_Site::on_trashed( $t['product'] );
$before = array( stock_of( $w['tang_s'] ), stock_of( $w['goby'] ), stock_of( $w['hawk'] ) );
$yes    = notice_post( $t['id'], 'put' );
check_same( 'setup: "Yes, list them" put 3 fish back', array( true, array( 1, 1, 1 ) ), array( ! empty( $yes['ok'] ), array( stock_of( $w['tang_s'] ), stock_of( $w['goby'] ), stock_of( $w['hawk'] ) ) ) );
check( 'the answer says an Undo is there', ! empty( $yes['undo'] ) && (int) $yes['undo'] === $t['id'], fh_test_export( $yes ) );
check( 'Relist::can_undo(): yes', method_exists( Relist::class, 'can_undo' ) && Relist::can_undo( Relist::entry( $t['id'] ) ) );

// What the next page shows: on an Invoices page the green line has an Undo button; elsewhere only a link.
method_exists( Relist_Site::class, 'handle_done' ) && Relist_Site::handle_done( $yes );
$done = notice_html( 'fishotel-misc-invoices' );
check( 'the green line on the Invoices page has an "Undo" button for this invoice', false !== strpos( $done, 'value="undo"' ) && false !== strpos( $done, 'name="invoice" value="' . $t['id'] . '"' ), $done );
check_contains( '… in plain words', 'Undo: take these 3 fish off sale again', $done );
method_exists( Relist_Site::class, 'handle_done' ) && Relist_Site::handle_done( $yes );
$done = notice_html( 'fishotel-misc-clean-room' );
check( 'on another admin page the green line has no button (a link to the invoice instead)', false === stripos( $done, '<button' ) && false === stripos( $done, '<form' ) && false !== strpos( $done, 'To undo this, open the invoice' ), $done );

// A forged Undo, and one from someone who may not manage the shop: refused.
$bad = Relist_Site::answer( array( 'invoice' => $t['id'], 'do' => 'undo', '_wpnonce' => 'nonce-forged' ), USER );
$GLOBALS['fh_current_user'] = OTHER;
$no_cap                     = Relist_Site::answer( array( 'invoice' => $t['id'], 'do' => 'undo', '_wpnonce' => wp_create_nonce( Relist::nonce_action( $t['id'] ) ) ), OTHER );
$GLOBALS['fh_current_user'] = USER;
check_same( 'a forged Undo and one without the right to manage the shop: refused, the stock stays', array( false, false, array( 1, 1, 1 ) ), array( ! empty( $bad['ok'] ), ! empty( $no_cap['ok'] ), array( stock_of( $w['tang_s'] ), stock_of( $w['goby'] ), stock_of( $w['hawk'] ) ) ) );

$calls = count( $GLOBALS['fh_wc']['stock_calls'] );
$undo  = notice_post( $t['id'], 'undo' );
check( 'Undo: ok', ! empty( $undo['ok'] ), fh_test_export( $undo ) );
check_same( '… every stock is exactly what it was before the click', $before, array( stock_of( $w['tang_s'] ), stock_of( $w['goby'] ), stock_of( $w['hawk'] ) ) );
check_same( '… three decreases, with WooCommerce\'s own stock function', array( 3, 'decrease' ), array( count( $GLOBALS['fh_wc']['stock_calls'] ) - $calls, end( $GLOBALS['fh_wc']['stock_calls'] )[2] ) );
check_contains( '… it says what it did', 'Undone', $undo['message'] );
check_same( '… the question waits again, as before the click', array( $t['id'] => 'ask' ), Relist::pending() );
check_same( '… nothing is remembered as put back (a line can go back again later)', 0, Relist::net( Relist::entry( $t['id'] ) ) );
check_contains( '… a note on the product', 'Stock -1', fh_test_export( get_post_meta( $w['goby'], Relist::PRODUCT_NOTES_META, true ) ) );
check_contains( '… that says it was an Undo', 'undo', strtolower( fh_test_export( get_post_meta( $w['goby'], Relist::PRODUCT_NOTES_META, true ) ) ) );
$calls = count( $GLOBALS['fh_wc']['stock_calls'] );
$again = notice_post( $t['id'], 'undo' );
check_same( 'a second Undo (two tabs): refused, nothing changes', array( false, 0 ), array( ! empty( $again['ok'] ), count( $GLOBALS['fh_wc']['stock_calls'] ) - $calls ) );
$rows = rows_by_name( Relist::ask( $t['store'], $t['shop'], $t['tanks'], $t['id'] ) );
check_same( 'after the Undo the Coral Goby can be put back again', array( false, true ), array( $rows['Test Coral Goby']['done'], $rows['Test Coral Goby']['ticked'] ) );

// A fish sold meanwhile: the Undo is refused in plain words and changes NOTHING (not even the other lines).
$t = fresh();
$w = $t['w'];
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
Relist_Site::on_trashed( $t['product'] );
notice_post( $t['id'], 'put' );
$GLOBALS['fh_wc']['products'][ $w['goby'] ]['data']['stock_quantity'] = 0; // The Coral Goby sold in the shop.
$calls = count( $GLOBALS['fh_wc']['stock_calls'] );
$undo  = notice_post( $t['id'], 'undo' );
check_same( 'a fish sold since: the Undo is refused', false, ! empty( $undo['ok'] ) );
check_same( '… nothing is changed: no stock call, the other lines stay listed', array( 0, 1, 0, 1 ), array( count( $GLOBALS['fh_wc']['stock_calls'] ) - $calls, stock_of( $w['tang_s'] ), stock_of( $w['goby'] ), stock_of( $w['hawk'] ) ) );
check_contains( '… it names the fish', 'Test Coral Goby', $undo['message'] );
check_contains( '… says it may have been sold', 'sold', $undo['message'] );
check_contains( '… says nothing was changed', 'Nothing was changed', $undo['message'] );
check_contains( '… and what to do', 'Check the orders', $undo['message'] );
check_same( '… the answer stays as it was (answered, 3 fish put back)', array( 'answered', 3 ), array( Relist::entry( $t['id'] )['state'], Relist::net( Relist::entry( $t['id'] ) ) ) );
// What the next page shows for a refusal: never the green "done" look (seen on the throwaway site: a refused Undo in a green box).
Relist_Site::handle_done( $undo );
$line = notice_html( 'fishotel-misc-invoices' );
check( 'a refused Undo is shown as a red line that says "Not undone", never as a green one', false !== strpos( $line, 'Not undone.' ) && 1 === preg_match( '/class="notice notice-error[^"]*fh-relist-done[^"]*"[^>]*><p>Not undone\./', $line ) && false === strpos( $line, 'notice-success' ), $line );
Relist_Site::handle_done( array( 'ok' => true, 'message' => 'Put back for sale: Test Coral Goby +1 (shop stock 0 → 1).', 'undo' => 0 ) );
check( '… and what was done stays green', false !== strpos( notice_html( 'fishotel-misc-invoices' ), 'class="notice notice-success' ) );

// The shop's stock raised by hand since: the Undo still takes off exactly what the click added.
$t = fresh();
$w = $t['w'];
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
Relist_Site::on_trashed( $t['product'] );
notice_post( $t['id'], 'put' );
$GLOBALS['fh_wc']['products'][ $w['goby'] ]['data']['stock_quantity'] = 4;
$undo = notice_post( $t['id'], 'undo' );
check_same( 'stock raised by hand since (1 → 4): the Undo takes off the 1 the click added', array( true, 3 ), array( ! empty( $undo['ok'] ), stock_of( $w['goby'] ) ) );

// No Undo after "No", after a restore, or for an invoice that is live again.
$t = fresh();
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
Relist_Site::on_trashed( $t['product'] );
$no = notice_post( $t['id'], 'leave' );
check( 'after "No": no Undo offered, and an Undo sent anyway is refused', empty( $no['undo'] ) && empty( notice_post( $t['id'], 'undo' )['ok'] ) );
$t = fresh();
$w = $t['w'];
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
Relist_Site::on_trashed( $t['product'] );
notice_post( $t['id'], 'put' );
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'publish';
Relist_Site::on_untrashed( $t['product'] ); // Restored: "take them off sale again?" is the question now.
$calls = count( $GLOBALS['fh_wc']['stock_calls'] );
$undo  = notice_post( $t['id'], 'undo' );
check_same( 'the invoice was restored meanwhile: an old Undo is refused, nothing changes, the restore question stays', array( false, 0, array( $t['id'] => 'restore' ) ), array( ! empty( $undo['ok'] ), count( $GLOBALS['fh_wc']['stock_calls'] ) - $calls, Relist::pending() ) );

// The invoice's own page offers the same Undo while it can be done.
$view = (string) file_get_contents( dirname( __DIR__ ) . '/views/invoice.php' );
check( 'the invoice\'s page offers the Undo too (a form with the invoice\'s nonce)', false !== strpos( $view, 'Relist::can_undo(' ) && false !== strpos( $view, 'Relist_Site::undo_form(' ) );

/* ================================================================== */
echo "\n17. Look-over: dates read 12-03-26, in the site's own day\n";
/* ================================================================== */

$t = fresh();
$w = $t['w'];
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
Relist_Site::on_trashed( $t['product'] );
notice_post( $t['id'], 'put' );
$note = (string) ( get_post_meta( $w['goby'], Relist::PRODUCT_NOTES_META, true )[0]['text'] ?? '' );
check( 'the note on the product ends with the day as 12-03-26', 1 === preg_match( '/: Test Coral Goby \(12-03-26(, [^)]+)?\)$/', $note ), $note );
check( '… no date with slashes but in the invoice\'s own title', ! preg_match( '#\d{1,2}/\d{1,2}/\d{2}#', str_replace( '"Tester Invoice (12/3/26)"', '', $note ) ), $note );
// The click was at 8:30 pm on December 3 on the site's clock (America/Chicago) — already December 4 in UTC.
$all  = get_option( Relist::OPTION );
$goby = line_id( $t['store'], $t['id'], 'Test Coral Goby' );
$all[ $t['id'] ]['lines'][ $goby ]['at'] = strtotime( '2026-12-04 02:30:00 UTC' );
update_option( Relist::OPTION, $all, false );
$row = rows_by_name( Relist::ask( $t['store'], $t['shop'], $t['tanks'], $t['id'] ) )['Test Coral Goby'];
check_same( 'a click at 8:30 pm reads as that evening\'s day (not the next day), with hyphens', 'Already put back for sale (+1 on 12-03-26) — it is never added twice.', $row['why'] );

/* ================================================================== */
echo "\n18. Review of the fix step: the Undo, refusals, and lines nobody could check\n";
/* ================================================================== */

/** An invoice cancelled (Products list), its question waiting. */
function cancelled_now() {
	$t = fresh();
	$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
	Relist_Site::on_trashed( $t['product'] );
	return $t;
}
/** Move every "put back" moment of an invoice into the past. */
function listed_ago( $id, $seconds ) {
	$all = get_option( Relist::OPTION );
	foreach ( (array) $all[ $id ]['lines'] as $line_id => $line ) {
		$all[ $id ]['lines'][ $line_id ]['at'] = time() - $seconds;
	}
	update_option( Relist::OPTION, $all, false );
}
/** A shop that can be told to refuse a stock change, or to let "another window" in first. */
class Odd_Shop extends Shop {
	public $refuse_decrease = false;
	public $race            = 0; // Fish another window adds to a stock just before this one does.
	public function stock_change( $product_id, $qty, $operation ) {
		if ( $this->refuse_decrease && 'decrease' === $operation ) {
			return array( 'ok' => false, 'before' => null, 'after' => null, 'error' => 'WooCommerce did not change the stock.' );
		}
		if ( $this->race > 0 && 'increase' === $operation ) {
			$GLOBALS['fh_wc']['products'][ (int) $product_id ]['data']['stock_quantity'] += $this->race;
			$this->race = 0;
		}
		return parent::stock_change( $product_id, $qty, $operation );
	}
}

// (a) The Undo stays after a later "Leave the shop stock as it is": the fish are still listed.
$t = cancelled_now();
$w = $t['w'];
notice_post( $t['id'], 'put' );
$leave = Relist::leave( $t['store'], $t['id'], USER, $t['shop'] );
check_same( 'a later "Leave the shop stock as it is": the 3 fish stay listed', array( true, 3, array( 1, 1, 1 ) ), array( ! empty( $leave['ok'] ), Relist::net( Relist::entry( $t['id'] ) ), array( stock_of( $w['tang_s'] ), stock_of( $w['goby'] ), stock_of( $w['hawk'] ) ) ) );
check( '… and the Undo is still offered (the fish are still for sale)', Relist::can_undo( Relist::entry( $t['id'] ) ) && '' !== Relist_Site::undo_form( $t['id'] ) );
check_contains( '… the answer says the fish put back before stay for sale', 'stay for sale', $leave['message'] );
$undo = notice_post( $t['id'], 'undo' );
check_same( '… and the Undo works: every stock back to 0', array( true, array( 0, 0, 0 ) ), array( ! empty( $undo['ok'] ), array( stock_of( $w['tang_s'] ), stock_of( $w['goby'] ), stock_of( $w['hawk'] ) ) ) );

// (b) When the Undo is offered: answered, fish still listed, within 15 minutes of the listing.
$mk = static function ( $state, $answer, $net, $ago = 0 ) {
	return array( 'state' => $state, 'answer' => $answer, 'lines' => array( 5 => array( 'net' => $net, 'target' => 1, 'at' => time() - $ago ) ) );
};
check_same( 'can_undo: after "Yes" with fish listed', true, Relist::can_undo( $mk( 'answered', 'put', 1 ) ) );
check_same( 'can_undo: nothing listed (a "No", or undone already): no', false, Relist::can_undo( $mk( 'answered', 'leave', 0 ) ) );
check_same( 'can_undo: while "take them off sale again?" stands (the invoice is back from the Trash): no', false, Relist::can_undo( $mk( 'restore', 'put', 1 ) ) );
check_same( 'can_undo: while the question waits: no', false, Relist::can_undo( $mk( 'ask', '', 1 ) ) );
check( 'the Undo is there for 15 minutes', defined( Relist::class . '::UNDO_SECONDS' ) && 900 === constant( Relist::class . '::UNDO_SECONDS' ) );
check_same( 'can_undo: 14 minutes after the listing: yes', true, Relist::can_undo( $mk( 'answered', 'put', 1, 14 * 60 ) ) );
check_same( 'can_undo: 16 minutes after the listing: no', false, Relist::can_undo( $mk( 'answered', 'put', 1, 16 * 60 ) ) );

$t = cancelled_now();
$w = $t['w'];
notice_post( $t['id'], 'put' );
listed_ago( $t['id'], 16 * 60 );
$calls = count( $GLOBALS['fh_wc']['stock_calls'] );
$late  = notice_post( $t['id'], 'undo' );
check_same( 'an Undo sent 16 minutes after the listing (a page left open): refused, no stock call', array( false, 0, 1 ), array( ! empty( $late['ok'] ), count( $GLOBALS['fh_wc']['stock_calls'] ) - $calls, stock_of( $w['goby'] ) ) );
check_contains( '… it says how long the Undo is there', '15 minutes', (string) $late['message'] );
check_contains( '… and what to do instead', 'by hand', (string) $late['message'] );
check_same( '… no Undo form is printed any more', '', Relist_Site::undo_form( $t['id'] ) );
check( '… the invoice\'s page says what to do once the Undo is gone', method_exists( Relist::class, 'undo_gone' ) && true === Relist::undo_gone( Relist::entry( $t['id'] ) ) && false === Relist::undo_gone( $mk( 'answered', 'put', 1 ) ) && false === Relist::undo_gone( $mk( 'answered', 'leave', 0, 99999 ) ) );

// (c) The invoice is live again but nothing told the memory (its product published by hand): an Undo is refused.
$t = cancelled_now();
$w = $t['w'];
notice_post( $t['id'], 'put' );
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'publish';
$calls = count( $GLOBALS['fh_wc']['stock_calls'] );
$undo  = notice_post( $t['id'], 'undo' );
check_same( 'the invoice is live again (the memory still says "answered"): the Undo is refused, nothing changes', array( false, 0, 1 ), array( ! empty( $undo['ok'] ), count( $GLOBALS['fh_wc']['stock_calls'] ) - $calls, stock_of( $w['goby'] ) ) );

// (d) "Sold since" is measured against the stock right after the listing, not against what was added.
$t                    = fresh();
$w                    = $t['w'];
$t['tanks']->groups[] = grp( 50, 'Test Coral Goby', $w['goby'], null, 5, 40 ); // Five more in another Clean Room tank.
$GLOBALS['fh_wc']['products'][ $w['goby'] ]['data']['stock_quantity'] = 4;    // The shop lists four of the six.
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status']     = 'trash';
Relist_Site::on_trashed( $t['product'] );
$goby = line_id( $t['store'], $t['id'], 'Test Coral Goby' );
$put  = Relist::put_back( $t['store'], $t['shop'], $t['tanks'], $t['id'], array( $goby ), USER );
check_same( 'setup: the goby goes back, shop stock 4 → 5', array( true, 5 ), array( ! empty( $put['ok'] ), stock_of( $w['goby'] ) ) );
check_same( 'the stock right after the listing is remembered on the line', 5, Relist::entry( $t['id'] )['lines'][ $goby ]['after'] ?? null );
$GLOBALS['fh_wc']['products'][ $w['goby'] ]['data']['stock_quantity'] = 4; // One sold.
$calls = count( $GLOBALS['fh_wc']['stock_calls'] );
$undo  = notice_post( $t['id'], 'undo' );
check_same( 'stock 5 right after the listing, 4 now (one sold): the Undo is refused, the stock stays 4', array( false, 0, 4 ), array( ! empty( $undo['ok'] ), count( $GLOBALS['fh_wc']['stock_calls'] ) - $calls, stock_of( $w['goby'] ) ) );
check_contains( '… with both numbers', 'was 5 right after the listing and is 4 now', (string) $undo['message'] );
$log = Relist::entry( $t['id'] )['log'];
check_contains( '… and the refusal is written on the invoice\'s own log', 'Not undone', (string) ( end( $log )['text'] ?? '' ) );

// Two lines of one invoice on ONE stock: the higher "right after" counts.
$t                    = fresh();
$w                    = $t['w'];
$t['tanks']->groups[] = grp( 51, 'Test Coral Goby', $w['goby'], null, 1, 41 );
$t['tanks']->groups[] = grp( 52, 'Test Coral Goby', $w['goby'], null, 5, 42 ); // Five more in a third Clean Room tank…
$GLOBALS['fh_wc']['products'][ $w['goby'] ]['data']['stock_quantity'] = 3;    // …of which the shop lists three.
$c                    = $t['publisher']->precheck( invoice_form( $w, 'Probe', array( tank_line( 'Test Coral Goby', 12, $w['goby'] ), array_merge( tank_line( 'Test Coral Goby', 51, $w['goby'] ), array( 'name' => 'Test Coral Goby (second tank)' ) ) ) ), USER, TODAY );
$d                    = $t['publisher']->publish( $c['id'], $c['token'], array_keys( (array) ( $c['report']['dup_keys'] ?? array() ) ), USER, TODAY );
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
$t['store']->save_invoice( $t['id'], array( 'state' => 'trashed' ), null, null, 0 );
delete_option( Relist::OPTION );
delete_option( Relist::PENDING_OPTION );
$two = (int) $d['id'];
$GLOBALS['fh_wc']['products'][ (int) $d['product_id'] ]['data']['status'] = 'trash';
Relist_Site::forget();
Relist_Site::on_trashed( (int) $d['product_id'] );
$yes = notice_post( $two, 'put' );
check_same( 'setup: two lines on one stock, both put back (3 → 4 → 5)', array( true, 5 ), array( ! empty( $yes['ok'] ), stock_of( $w['goby'] ) ) );
$GLOBALS['fh_wc']['products'][ $w['goby'] ]['data']['stock_quantity'] = 4; // One sold.
$undo = notice_post( $two, 'undo' );
check_same( '… one sold since (5 → 4): the Undo is refused — measured against 5, the stock after the LAST of the two lines — and the stock stays 4', array( false, 4 ), array( ! empty( $undo['ok'] ), stock_of( $w['goby'] ) ) );

// (e) A stock the shop no longer counts: refused, nothing changes.
$t = cancelled_now();
$w = $t['w'];
notice_post( $t['id'], 'put' );
$GLOBALS['fh_wc']['products'][ $w['goby'] ]['data']['manage_stock'] = false;
$calls = count( $GLOBALS['fh_wc']['stock_calls'] );
$undo  = notice_post( $t['id'], 'undo' );
check_same( 'the shop stopped counting one of the stocks: the Undo is refused, no stock call', array( false, 0 ), array( ! empty( $undo['ok'] ), count( $GLOBALS['fh_wc']['stock_calls'] ) - $calls ) );
check_contains( '… and it says so', 'does not count its stock any more', (string) $undo['message'] );

// (f) Another invoice's fish listed on the same stock afterwards: this invoice's Undo is refused (it would take off the other's fish).
$t                    = cancelled_now();
$w                    = $t['w'];
$goby                 = line_id( $t['store'], $t['id'], 'Test Coral Goby' );
Relist::put_back( $t['store'], $t['shop'], $t['tanks'], $t['id'], array( $goby ), USER );                     // Invoice A: stock 0 → 1.
$GLOBALS['fh_wc']['products'][ $w['goby'] ]['data']['stock_quantity'] = 0;                                    // A customer buys it.
$all = get_option( Relist::OPTION );
$all[777] = array( 'title' => 'Other Invoice (12/3/26)', 'state' => 'answered', 'answer' => 'put', 'how' => 'trash', 'at' => time(), 'log' => array(), 'lines' => array( 9001 => array( 'net' => 1, 'target' => $w['goby'], 'parent' => $w['goby'], 'label' => 'Test Coral Goby', 'at' => time(), 'after' => 1 ) ) );
update_option( Relist::OPTION, $all, false );
$GLOBALS['fh_wc']['products'][ $w['goby'] ]['data']['stock_quantity'] = 1;                                    // Invoice B cancelled, "Yes": 0 → 1.
$calls = count( $GLOBALS['fh_wc']['stock_calls'] );
$undo  = notice_post( $t['id'], 'undo' );
check_same( 'another cancelled invoice listed a fish on the same stock afterwards: this Undo is refused, the stock stays 1', array( false, 0, 1 ), array( ! empty( $undo['ok'] ), count( $GLOBALS['fh_wc']['stock_calls'] ) - $calls, stock_of( $w['goby'] ) ) );
check_contains( '… it names the other invoice', 'Other Invoice (12/3/26)', (string) $undo['message'] );
check_contains( '… and says what to do', 'by hand', (string) $undo['message'] );

// (g) The Undo takes the invoice's lock (two tabs at the same moment).
$t = cancelled_now();
$w = $t['w'];
notice_post( $t['id'], 'put' );
$t['store']->lock_relist( $t['id'] ); // Another window is working on this invoice right now.
$calls = count( $GLOBALS['fh_wc']['stock_calls'] );
$undo  = notice_post( $t['id'], 'undo' );
$t['store']->unlock_relist( $t['id'] );
check_same( 'an Undo while another window works on the same invoice: refused, no stock call', array( false, 0 ), array( ! empty( $undo['ok'] ), count( $GLOBALS['fh_wc']['stock_calls'] ) - $calls ) );
check_contains( '… it says another window', 'another window', (string) $undo['message'] );
$undo = notice_post( $t['id'], 'undo' );
check( '… and afterwards the lock is free again: the Undo goes through', ! empty( $undo['ok'] ) && array() === $t['store']->relist_locks );
$stored = Relist::entry( $t['id'] )['lines'][ line_id( $t['store'], $t['id'], 'Test Coral Goby' ) ];
check( 'after an Undo the line forgets its "stock right after" (a later listing writes a new one)', 0 === (int) $stored['net'] && ! array_key_exists( 'after', $stored ), fh_test_export( $stored ) );

// (h) An Undo that could take nothing off does not say "ok".
$t    = cancelled_now();
$odd  = new Odd_Shop();
Relist_Site::use_services( $t['store'], $odd, $t['tanks'] );
notice_post( $t['id'], 'put' );
$odd->refuse_decrease = true;
$undo                 = notice_post( $t['id'], 'undo' );
check_same( 'WooCommerce refuses every decrease: the Undo does not answer "ok", the fish stay listed', array( false, 3 ), array( ! empty( $undo['ok'] ), Relist::net( Relist::entry( $t['id'] ) ) ) );
check_contains( '… and names what was not taken off', 'Not taken off', (string) $undo['message'] );

// (i) Nothing was added: no Undo is offered, and no Undo form is printed.
$t   = cancelled_now();
$w   = $t['w'];
$put = Relist::put_back( $t['store'], $t['shop'], $t['tanks'], $t['id'], array( line_id( $t['store'], $t['id'], 'Test Royal Dottyback' ) ), USER );
check_same( 'a click that added nothing offers no Undo', array( 0, true ), array( (int) ( $put['added'] ?? -1 ), empty( $put['undo'] ) ) );
check_same( '… and no Undo form is printed for it', '', Relist_Site::undo_form( $t['id'] ) );
$view = (string) file_get_contents( dirname( __DIR__ ) . '/views/invoice.php' );
check( 'the invoice\'s page prints the Undo only for an invoice that is cancelled now', false !== strpos( $view, '$fh_cancelled && Relist::can_undo( $fh_relist )' ) );
check( '… and says what to do once the 15 minutes are over', false !== strpos( $view, 'Relist::undo_gone( $fh_relist )' ) );

// (j) A refused line is never a green "done": said in red, with the reason, and the question still waits.
$t     = cancelled_now();
$w     = $t['w'];
$dotty = line_id( $t['store'], $t['id'], 'Test Royal Dottyback' ); // The shop (1) already counts it.
$put   = Relist::put_back( $t['store'], $t['shop'], $t['tanks'], $t['id'], array( $dotty ), USER );
check_same( 'a ticked line the shop already counts (a dialog left open): not "ok", stock unchanged', array( false, 1 ), array( ! empty( $put['ok'] ), stock_of( $w['dotty'] ) ) );
check_contains( '… it says "Not put back" and why', 'Not put back: Test Royal Dottyback — Already for sale', (string) $put['message'] );
check( '… with no colon after a colon', false === strpos( (string) $put['message'], 'Dottyback: Already' ), (string) $put['message'] );
check_same( '… and the question still waits (nothing was answered)', array( $t['id'] => 'ask' ), Relist::pending() );
Relist_Site::handle_done( $put );
$line = notice_html( 'fishotel-misc-invoices' );
check( '… the next page shows it in red, never green', false !== strpos( $line, 'notice-error' ) && false === strpos( $line, 'notice-success' ), $line );

// The same through the cancel itself (the dialog's answer travels with the Trash): red, and a good answer keeps its Undo.
$t     = fresh();
$w     = $t['w'];
$dotty = line_id( $t['store'], $t['id'], 'Test Royal Dottyback' );
answer_request( $t['id'], 'put', array( $dotty ) );
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
Relist_Site::on_trashed( $t['product'] );
$_REQUEST = array();
$line     = notice_html( 'fishotel-misc-invoices' );
check( 'the dialog\'s answer travelling with the cancel, refused: shown in red on the next page', false !== strpos( $line, 'Not put back' ) && 1 === preg_match( '/class="notice notice-error[^"]*fh-relist-done/', $line ) && 0 === preg_match( '/class="notice notice-success[^"]*fh-relist-done/', $line ), $line );
$t    = fresh();
$goby = line_id( $t['store'], $t['id'], 'Test Coral Goby' );
answer_request( $t['id'], 'put', array( $goby ) );
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'trash';
Relist_Site::on_trashed( $t['product'] );
$_REQUEST = array();
$line     = notice_html( 'fishotel-misc-invoices' );
check( 'the dialog\'s answer travelling with the cancel, done: green, with the Undo button for that invoice', 1 === preg_match( '/class="notice notice-success[^"]*fh-relist-done/', $line ) && false !== strpos( $line, 'value="undo"' ) && false !== strpos( $line, 'name="invoice" value="' . $t['id'] . '"' ), $line );

// "Yes, list them" from a page left open, when nothing can go back by itself any more: red, with the reason.
$t = cancelled_now();
$w = $t['w'];
foreach ( array( 'tang_s', 'goby', 'hawk' ) as $fish ) {
	$GLOBALS['fh_wc']['products'][ $w[ $fish ] ]['data']['stock_quantity'] = 5; // Somebody listed them meanwhile.
}
$calls = count( $GLOBALS['fh_wc']['stock_calls'] );
$yes   = notice_post( $t['id'], 'put' );
check_same( '"Yes, list them" when the shop already counts every fish: not "ok", no stock call', array( false, 0 ), array( ! empty( $yes['ok'] ), count( $GLOBALS['fh_wc']['stock_calls'] ) - $calls ) );
check( '… it does not say "Nothing was ticked" (the owner pressed Yes and saw no tick)', false === strpos( (string) $yes['message'], 'Nothing was ticked' ), (string) $yes['message'] );
check_contains( '… it says why', 'already counts', (string) $yes['message'] );
check_same( '… and the question still waits', array( $t['id'] => 'ask' ), Relist::pending() );

// (k) The stock moved between the look and the change (two people, the same fish on two invoices, the same second).
$t   = cancelled_now();
$w   = $t['w'];
$odd = new Odd_Shop();
Relist_Site::use_services( $t['store'], $odd, $t['tanks'] );
$goby      = line_id( $t['store'], $t['id'], 'Test Coral Goby' );
$odd->race = 1; // Another window lists the same single goby a moment earlier: 0 → 1.
$put       = Relist::put_back( $t['store'], $odd, $t['tanks'], $t['id'], array( $goby ), USER );
check_same( 'another window raised the same stock a moment earlier: this click adds nothing — one goby, stock 1, not 2', array( false, 1, 0 ), array( ! empty( $put['ok'] ), stock_of( $w['goby'] ), Relist::net( Relist::entry( $t['id'] ) ) ) );
check_contains( '… and it says the stock changed at that moment', 'changed at this very moment', (string) $put['message'] );

// (l) A line that was not picked from a tank: when Systems knows that fish, a tick by hand never lists more than stand free in the Clean Room.
$t       = cancelled_now();
$w       = $t['w'];
$chromis = rows_by_name( Relist::ask( $t['store'], $t['shop'], $t['tanks'], $t['id'] ) )['Test Blue Chromis'];
check_same( 'Systems has no tank group of that fish: the person decides, as before (2 can be ticked, never ticked for you)', array( true, false, 2 ), array( $chromis['can_tick'], $chromis['ticked'], $chromis['back'] ) );
$spa                  = grp( 60, 'Test Blue Chromis', $w['chromis'], null, 10, 5 );
$spa['where']         = 'spa';
$t['tanks']->groups[] = $spa;
$chromis              = rows_by_name( Relist::ask( $t['store'], $t['shop'], $t['tanks'], $t['id'] ) )['Test Blue Chromis'];
check_same( 'Systems knows the fish: 10 in the Spa, none in the Clean Room — the tick is not offered', array( false, false, 0 ), array( $chromis['can_tick'], $chromis['ticked'], $chromis['back'] ) );
check_contains( '… it says why', 'Clean Room', (string) $chromis['why'] );
check_contains( '… and what to do if that is wrong', 'by hand', (string) $chromis['why'] );
$put = Relist::put_back( $t['store'], $t['shop'], $t['tanks'], $t['id'], array( (int) $chromis['line_id'] ), USER );
check_same( '… and sent ticked anyway, the stock stays 0', 0, stock_of( $w['chromis'] ) );
$t['tanks']->groups[] = grp( 61, 'Test Blue Chromis', $w['chromis'], null, 1, 22 ); // One stands in a Clean Room tank.
$chromis              = rows_by_name( Relist::ask( $t['store'], $t['shop'], $t['tanks'], $t['id'] ) )['Test Blue Chromis'];
check_same( 'one free in the Clean Room, shop stock 0: a tick by hand adds 1 of the 2, never 2', array( true, false, 1 ), array( $chromis['can_tick'], $chromis['ticked'], $chromis['back'] ) );
Relist::put_back( $t['store'], $t['shop'], $t['tanks'], $t['id'], array( (int) $chromis['line_id'] ), USER );
check_same( '… ticked: shop stock 0 → 1', 1, stock_of( $w['chromis'] ) );

// (m) Words that tell the truth about a tick that cannot be set.
$t = cancelled_now();
$w = $t['w'];
foreach ( array( 'tang_s', 'goby', 'hawk', 'fire', 'chromis' ) as $fish ) {
	$GLOBALS['fh_wc']['products'][ $w[ $fish ] ]['data']['stock_quantity'] = 5;
}
$t['tanks']->groups[] = grp( 62, 'Test Blue Chromis', $w['chromis'], null, 1, 22 );
$ask                  = Relist::ask( $t['store'], $t['shop'], $t['tanks'], $t['id'] );
$tickable             = array_filter( $ask['rows'], static function ( $r ) { return ! empty( $r['can_tick'] ); } );
check_same( 'setup: not one line of this invoice can be ticked', array(), array_column( $tickable, 'name' ) );
$html = notice_html( 'fishotel-misc-invoices' );
check( 'the waiting question does not ask for a tick nobody can set', false === strpos( $html, 'tick any that should' ), $html );
check_contains( '… it says to open it to see why', 'Open it to see why line by line', $html );
$t    = cancelled_now();
$html = notice_html( 'fishotel-misc-invoices' );
check( 'with lines to put back, the full question is asked as before', false !== strpos( $html, 'Put its 3 fish back for sale?' ) );

// (n) A question already waiting is answered by the "Delete permanently" window's answer.
$t    = cancelled_now();
$w    = $t['w'];
$goby = line_id( $t['store'], $t['id'], 'Test Coral Goby' );
Relist_Site::forget();
answer_request( $t['id'], 'put', array( $goby ) );
delete_for_good( $t );
$_REQUEST = array();
check_same( 'in the Trash with its question waiting, then "Delete permanently" with the window\'s answer: applied (0 → 1), nothing waits', array( 1, array() ), array( stock_of( $w['goby'] ), Relist::pending() ) );

// (o) The quiet line of other pages counts an invoice back from the Trash too.
$t = cancelled_now();
notice_post( $t['id'], 'put' );
$GLOBALS['fh_wc']['products'][ $t['product'] ]['data']['status'] = 'publish';
Relist_Site::on_untrashed( $t['product'] );
notice_html( 'fishotel-misc-invoices' ); // (the green line of the "Yes" is shown once)
$quiet = notice_html( 'fishotel-misc-clean-room' );
check_contains( 'an invoice back from the Trash: the quiet line of other pages says so', '1 invoice back from the Trash is waiting for your answer', $quiet );
check( '… still with no button', false === stripos( $quiet, '<button' ) && false === stripos( $quiet, '<form' ) );

// (p) A line that names its size in Systems' own word, while the shop's size has another name.
$t                    = fresh();
$w                    = $t['w'];
$t['tanks']->groups[] = grp( 63, 'Test Clown Tang', $w['tang'], 'small', 1, 30 );
$t['tanks']->groups[] = grp( 64, 'Test Clown Tang', $w['tang'], 'small', 2, 31 );
$id                   = one_fish_invoice( $t, tank_line( 'Test Clown Tang small', 63, $w['tang'], 1, 'small', $w['tang_s'] ) );
$t['tanks']->groups[0]['alive'] = 0;
$t['tanks']->groups[0]['open']  = false; // Group 11 (the 2-3 ones) is empty.
$GLOBALS['fh_wc']['products'][ $w['tang_s'] ]['data']['stock_quantity'] = 1;
$row = Relist::ask( $t['store'], $t['shop'], $t['tanks'], $id )['rows'][0];
check_same( 'the line says "small", the shop\'s size is "2-3": the other "small" group still counts — 3 in the Clean Room, shop 1, the line is ticked', array( true, 1 ), array( $row['ticked'], $row['back'] ) );

// (q) The times on the invoice's "Shop stock after cancelling" card read like every other date here.
check( 'Relist::moment() exists', method_exists( Relist::class, 'moment' ) );
check_same( 'a log time reads 12-03-26 8:30 pm (the site\'s own clock)', '12-03-26 8:30 pm', method_exists( Relist::class, 'moment' ) ? Relist::moment( strtotime( '2026-12-04 02:30:00 UTC' ) ) : null );
check( '… and the card uses it', false !== strpos( $view, 'Relist::moment(' ) );

// (r) Both tables of the Invoices list scroll inside themselves on a phone (the page itself never scrolls sideways).
$css = (string) file_get_contents( dirname( __DIR__ ) . '/css/invoices-admin.css' );
check( 'a phone: the invoices table AND the "Made by hand" table scroll inside themselves', 1 === preg_match( '/@media \(max-width: 900px\) \{[^}]*\.fh-inv-list,\s*\.fh-inv-hand \{ display: block; overflow-x: auto; max-width: 100%; \}/s', $css ) );

// (s) An invoice that an order contains: the page says what to do instead of only "not here".
$rules_src = (string) file_get_contents( dirname( __DIR__ ) . '/class-rules.php' );
check( 'an invoice an order contains: "not moved to the Trash here" also says where it can be cancelled', false !== strpos( $rules_src, 'so it is not moved to the Trash here. To cancel it anyway, go to Products, find this invoice and press Trash there: you are then asked whether its fish go back for sale.' ) );
check( '… and a paid order that was cancelled no longer reads PAID beside it', false !== strpos( $view, "__( 'was paid — order cancelled', 'fishotel-misc-plugin' )" ) );

fh_finish();
