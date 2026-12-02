<?php
/**
 * The Weather box on a local pickup — one line, "Local pickup — no weather
 * check", with the pickup day; no "Not checked yet", no Check button. An
 * order that is no pickup draws the box as before.
 *
 * Invented orders and dates. No WordPress, no WooCommerce.
 *
 * Run from the plugin root:
 *   php includes/sections/weather/tests/meta-box-pickup-test.php
 *
 * @package FisHotel\Misc\Sections\Weather
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/fake-order.php';

if ( ! function_exists( 'esc_html_e' ) ) {
	function esc_html_e( $text, $domain = null ) {
		echo esc_html( $text );
	}
}
if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text, $domain = null ) {
		return esc_html( $text );
	}
}
if ( ! function_exists( 'disabled' ) ) {
	function disabled( $a, $b = true, $echo = true ) {
		if ( (string) $a === (string) $b ) {
			echo ' disabled="disabled"';
		}
	}
}
if ( ! function_exists( 'esc_textarea' ) ) {
	function esc_textarea( $text ) {
		return esc_html( $text );
	}
}

require_once FISHOTEL_MISC_PATH . 'includes/sections/weather/class-admin.php';

use FisHotel\Misc\Sections\Weather\Admin;

$admin = new Admin();

echo "A local pickup\n";
$pickup = new WC_Order( 5012, 'processing', array( '_fishotel_pickup' => '1', '_fishotel_pickup_date' => '2026-12-07' ) );
$html   = $admin->render_box_body( $pickup );
check( 'one line: Local pickup — no weather check', false !== strpos( $html, 'Local pickup — no weather check' ) );
check( '… with the pickup day', false !== strpos( $html, 'December 7, 2026' ) );
check( '… no "Not checked yet", no delivery line, no Check button', false === strpos( $html, 'Not checked yet' ) && false === strpos( $html, 'no delivery date on this order' ) && false === strpos( $html, 'fh-weather-check' ) );
check( '… still the box the script knows, with its order id', false !== strpos( $html, 'class="fh-weather-box"' ) && false !== strpos( $html, 'data-order-id="5012"' ) );

$noday = new WC_Order( 5013, 'on-hold', array( '_fishotel_pickup' => '1' ) );
$html  = $admin->render_box_body( $noday );
check( 'a pickup with no day yet: the line, and no date made up', false !== strpos( $html, 'Local pickup — no weather check' ) && false === strpos( $html, ', 20' ) );

echo "\nAn order that is no pickup\n";
$plain = new WC_Order( 5014, 'processing', array() );
$html  = $admin->render_box_body( $plain );
check( 'no date: the box as before — no delivery date, Not checked yet, the button (off)', false === strpos( $html, 'Local pickup' ) && false !== strpos( $html, 'no delivery date on this order' ) && false !== strpos( $html, 'Not checked yet' ) && false !== strpos( $html, 'fh-weather-check' ) );
$dated = new WC_Order( 5015, 'processing', array( '_fishotel_shipping_date' => '2026-12-08' ) );
$html  = $admin->render_box_body( $dated );
check( 'a delivery date: the box as before', false === strpos( $html, 'Local pickup' ) && false !== strpos( $html, 'December 8, 2026' ) && false !== strpos( $html, 'fh-weather-check' ) );

fh_finish();
