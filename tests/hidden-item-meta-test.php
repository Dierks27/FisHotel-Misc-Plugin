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

	// An invoice kept as one line may hold more fish than any fixed list: the keys are matched by their pattern.
	check( 'a reservation of the 76th fish (_fh_stay_75) and of the 121st (_fh_stay_seen_120) are the plugin\'s own', method_exists( $class, 'is_ours' ) && $class::is_ours( '_fh_stay_75' ) && $class::is_ours( '_fh_stay_seen_120' ) && $class::is_ours( '_fh_stay_ignore_999' ) && $class::is_ours( '_fh_sticker' ) );
	check( '… a key that only looks like one is not', method_exists( $class, 'is_ours' ) && ! $class::is_ours( '_fh_stayx' ) && ! $class::is_ours( '_fh_stay_' ) && ! $class::is_ours( 'Size' ) && ! $class::is_ours( '_fh_sticker_2' ) && ! $class::is_ours( array( '_fh_stay' ) ) );
	$shown = method_exists( $class, 'drop_formatted' ) ? $class::drop_formatted(
		array(
			11 => (object) array( 'key' => '_fh_stay_75', 'display_key' => '_fh_stay_75' ),
			12 => (object) array( 'key' => 'Size', 'display_key' => 'Size' ),
			13 => (object) array( 'key' => '_fh_stay_seen_61', 'display_key' => '_fh_stay_seen_61' ),
		),
		null
	) : null;
	check( 'the details the order screen lists drop every such key, however many fish (and keep the rest, by their ids)', is_array( $shown ) && array( 12 ) === array_keys( $shown ) );
	check( 'something that is not a list is handed back as it came', method_exists( $class, 'drop_formatted' ) && 'x' === $class::drop_formatted( 'x', null ) );

	$plugin = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-plugin.php' );
	$admin  = strpos( $plugin, 'if ( is_admin() ) {' );
	$hook   = strpos( $plugin, "add_filter( 'woocommerce_hidden_order_itemmeta', array( Hidden_Item_Meta::class, 'hide' ) );" );
	check( 'it is hooked by the plugin itself, in wp-admin only', false !== $admin && false !== $hook && $hook > $admin );
	$hook2  = strpos( $plugin, "add_filter( 'woocommerce_order_item_get_formatted_meta_data', array( Hidden_Item_Meta::class, 'drop_formatted' ), 10, 2 );" );
	check( '… and the list of details too, in wp-admin only', false !== $hook2 && $hook2 > $admin );
}

echo "\n" . ( $fh_failures ? "$fh_failures of $fh_checks checks FAILED\n" : "All $fh_checks checks passed\n" );
exit( $fh_failures ? 1 : 0 );
