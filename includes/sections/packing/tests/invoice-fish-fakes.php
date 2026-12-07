<?php
/**
 * The invented shop the invoice-fish tests share: the catalogue, the
 * Invoices section's and the Systems section's contracts as Packing meets
 * them (answering from the test's records, every call counted), and a few
 * helpers. Every name and number is invented.
 *
 * Required by invoice-fish-test.php and invoice-fish-fix-test.php; run on
 * its own it only defines them.
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Packing\Boxes;
use FisHotel\Misc\Sections\Packing\Order_Packing;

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

/*
 * The Invoices section's grouped read: the lines of every invoice product
 * asked, in one call (builder invoices and invoices made by hand alike).
 */
$GLOBALS['fh_invp_calls'] = array();
function fishotel_invoices_fish_for_products( $product_ids ) {
	$ids = array_values( array_unique( array_map( 'intval', (array) $product_ids ) ) );
	sort( $ids );
	$GLOBALS['fh_invp_calls'][] = $ids;
	$out                        = array();
	foreach ( $GLOBALS['fh_inv'] as $invoices ) {
		foreach ( $invoices as $one ) {
			if ( in_array( (int) $one['product_id'], $ids, true ) ) {
				$out[ (int) $one['product_id'] ] = $one['lines'];
			}
		}
	}
	return $out;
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
	$GLOBALS['fh_invp_calls'] = array();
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
