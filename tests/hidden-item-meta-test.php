<?php
/**
 * The order screen's line details the plugin keeps for itself are not
 * shown there: the Systems reservation of a fish (`_fh_stay`, and the
 * same keys with "_<n>" for one fish of an invoice kept as one line), when
 * it was first seen open (`_fh_stay_seen`), its earlier groups and the
 * "Ignore" mark, and the free-sticker mark (`_fh_sticker`). Through
 * WooCommerce's own filter woocommerce_hidden_order_itemmeta, in wp-admin
 * only, whatever section is switched on; what other code hides stays
 * hidden. Customers never saw them (WooCommerce hides "_" keys there).
 *
 * Invented keys only. No WordPress, no WooCommerce.
 *
 * Run from the plugin root:
 *   php tests/hidden-item-meta-test.php
 *
 * @package FisHotel\Misc
 */

define( 'ABSPATH', __DIR__ . '/' );

$fh_checks   = 0;
$fh_failures = 0;

function check( $label, $condition, $detail = '' ) {
	global $fh_checks, $fh_failures;
	$fh_checks++;
	if ( $condition ) {
		echo "  ok   $label\n";
		return;
	}
	$fh_failures++;
	echo "  FAIL $label" . ( '' !== $detail ? "\n       $detail" : '' ) . "\n";
}

$file = dirname( __DIR__ ) . '/includes/class-hidden-item-meta.php';
check( 'the file is there', is_readable( $file ) );
if ( is_readable( $file ) ) {
	require_once $file;
}
$class = '\\FisHotel\\Misc\\Hidden_Item_Meta';

if ( class_exists( $class ) ) {
	$hidden = $class::hide( array( '_reduced_stock', '_fh_invoice_lines' ) );
	foreach ( array( '_fh_stay', '_fh_stay_seen', '_fh_stay_was', '_fh_stay_ignore', '_fh_sticker', '_fh_stay_0', '_fh_stay_seen_3', '_fh_stay_was_12', '_fh_stay_ignore_1' ) as $key ) {
		check( "$key is hidden", in_array( $key, $hidden, true ) );
	}
	check( 'what WooCommerce and the theme already hide stays hidden, first', array( '_reduced_stock', '_fh_invoice_lines' ) === array_slice( $hidden, 0, 2 ) );
	check( 'each key once', count( $hidden ) === count( array_unique( $hidden ) ) );
	check( 'a detail a person reads is not hidden (Size, Sticker, Includes)', ! in_array( 'Size', $hidden, true ) && ! in_array( 'Sticker', $hidden, true ) && ! in_array( 'Includes', $hidden, true ) );
	check( 'something that is not a list is answered with the plugin\'s keys only', in_array( '_fh_stay', $class::hide( null ), true ) );

	$plugin = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-plugin.php' );
	$admin  = strpos( $plugin, 'if ( is_admin() ) {' );
	$hook   = strpos( $plugin, "add_filter( 'woocommerce_hidden_order_itemmeta', array( Hidden_Item_Meta::class, 'hide' ) );" );
	check( 'it is hooked by the plugin itself, in wp-admin only', false !== $admin && false !== $hook && $hook > $admin );
}

echo "\n" . ( $fh_failures ? "$fh_failures of $fh_checks checks FAILED\n" : "All $fh_checks checks passed\n" );
exit( $fh_failures ? 1 : 0 );
