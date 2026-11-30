<?php
/**
 * The 4x6 invoice: a large-print invoice for a sticker-letter order,
 * printed on the label printer (RX106HD) by the Print Watcher.
 *
 * Played headless through stand-ins for WooCommerce's orders, refunds and
 * order totals: what the document says (stickers only, stickers with
 * several medications, a refund, a customer note, a guest order, a long
 * order that flows onto a second page), the file names, and who may print
 * it (capability, nonce), the order screen's box, the order action, the
 * bulk action, the Today line's links and the box's place beside
 * ShipTracker's letter box.
 *
 * Every name, address, order and price here is invented.
 *
 * Run from the plugin root:
 *   php includes/sections/sticker-giveaway/tests/invoice-4x6-test.php
 *
 * @package FisHotel\Misc\Sections\Sticker_Giveaway
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Sticker_Giveaway\Invoice_4x6;
use FisHotel\Misc\Sections\Sticker_Giveaway\Invoice_Screens;
use FisHotel\Misc\Sections\Sticker_Giveaway\Letter;
use FisHotel\Misc\Sections\Edit_Screens\Layouts;

$GLOBALS['fh_hooks'] = array();
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['fh_hooks'][ $hook ][] = $callback;
}
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['fh_hooks'][ $hook ][] = $callback;
}
function is_admin() {
	return true;
}
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}
function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}
function esc_url( $url ) {
	return htmlspecialchars( (string) $url, ENT_QUOTES, 'UTF-8' );
}
function esc_html__( $text, $domain = null ) {
	return esc_html( $text );
}
function esc_js( $text ) {
	return addslashes( (string) $text );
}
function wp_strip_all_tags( $text ) {
	return trim( strip_tags( (string) $text ) );
}
function wc_price( $amount, $args = array() ) {
	$amount = (float) $amount;
	$symbol = 'EUR' === ( $args['currency'] ?? '' ) ? '&euro;' : '&#36;';
	return ( $amount < 0 ? '-' : '' ) . '<span class="woocommerce-Price-amount amount"><bdi><span class="woocommerce-Price-currencySymbol">' . $symbol . '</span>' . number_format( abs( $amount ), 2 ) . '</bdi></span>';
}
$GLOBALS['fh_transients'] = array();
function set_transient( $key, $value, $expiration = 0 ) {
	$GLOBALS['fh_transients'][ $key ] = $value;
	return true;
}
function get_transient( $key ) {
	return $GLOBALS['fh_transients'][ $key ] ?? false;
}
function delete_transient( $key ) {
	unset( $GLOBALS['fh_transients'][ $key ] );
	return true;
}
// What the PDF maker is given (render_pdf()): a stand-in that keeps its options.
eval( 'namespace Dompdf; class Dompdf { public static $last = array(); public function __construct( $o = array() ) { self::$last = $o; } public function loadHtml( $h, $e = null ) {} public function setPaper( $p, $o = "portrait" ) { self::$last["paper"] = array( $p, $o ); } public function render() {} public function output() { return "%PDF-1.7 stand-in"; } }' );
// ShipTracker 1.10.0's letters, as a test sets them (order id => rows).
$GLOBALS['fh_letters'] = array();
class FST_Letters {
	public static function get_by_order( $order_id ) {
		return $GLOBALS['fh_letters'][ $order_id ] ?? array();
	}
}
function wc_get_price_decimals() {
	return 2;
}
function get_woocommerce_currency_symbol() {
	return '&#36;';
}
function admin_url( $path = '' ) {
	return 'https://example.test/wp-admin/' . $path;
}
function add_query_arg( $args, $url ) {
	$sep = false === strpos( $url, '?' ) ? '?' : '&';
	return $url . $sep . http_build_query( $args );
}
function remove_query_arg( $key, $url ) {
	return $url;
}
function wp_create_nonce( $action ) {
	return substr( md5( 'salt' . $action . ( $GLOBALS['fh_user'] ?? 1 ) ), 0, 10 );
}
function wp_verify_nonce( $nonce, $action ) {
	return is_string( $nonce ) && wp_create_nonce( $action ) === $nonce ? 1 : false;
}
function current_user_can( $cap ) {
	return in_array( $cap, $GLOBALS['fh_caps'] ?? array(), true );
}
function wc_get_order( $id ) {
	return $GLOBALS['fh_orders'][ (int) $id ] ?? false;
}
function wc_get_page_screen_id( $page ) {
	return 'woocommerce_page_wc-orders';
}
function get_post_meta( $id, $key, $single = false ) {
	return $GLOBALS['fh_meta'][ $id ][ $key ] ?? '';
}
function taxonomy_exists( $taxonomy ) {
	return false;
}
function add_meta_box( $id, $title, $callback, $screen, $context = 'advanced', $priority = 'default' ) {
	$GLOBALS['fh_boxes'][] = compact( 'id', 'title', 'screen', 'context', 'priority' ) + array( 'callback' => $callback );
}
function get_current_user_id() {
	return 1;
}

// The theme's answer, as the theme has it (inc/medication-store/helpers.php).
function fishotel_is_ea_fulfilled_product( $product_id, $variation_id = 0 ) {
	return 'ea' === get_post_meta( (int) $product_id, '_fishotel_fulfillment', true ) && '' !== (string) get_post_meta( (int) $product_id, '_fishotel_ea_sku', true );
}

require_once FISHOTEL_MISC_PATH . 'includes/class-dates.php';
require_once FISHOTEL_MISC_PATH . 'includes/sections/sticker-giveaway/class-cart.php';
require_once FISHOTEL_MISC_PATH . 'includes/sections/sticker-giveaway/class-invoice-4x6.php';
require_once FISHOTEL_MISC_PATH . 'includes/sections/sticker-giveaway/class-invoice-screens.php';
require_once FISHOTEL_MISC_PATH . 'includes/sections/edit-screens/class-layouts.php';

/**
 * An invented product: a sticker design (a variation) or anything else.
 */
class WC_Product {
	public $id;
	public $name;
	public $labels;
	public function __construct( $id, $name, array $labels = array() ) {
		$this->id     = $id;
		$this->name   = $name;
		$this->labels = $labels;
	}
	public function get_name() {
		return $this->name;
	}
	public function is_type( $type ) {
		return 'variation' === $type && (bool) $this->labels;
	}
	public function get_variation_attributes() {
		return $this->labels;
	}
}

/**
 * An order line as WooCommerce keeps it.
 */
class WC_Order_Item_Product {
	public $name;
	public $qty;
	public $product_id;
	public $variation_id;
	public $meta;
	public $product;
	public function __construct( $name, $qty, $product_id, $variation_id = 0, array $meta = array(), $product = null ) {
		$this->name         = $name;
		$this->qty          = $qty;
		$this->product_id   = $product_id;
		$this->variation_id = $variation_id;
		$this->meta         = $meta;
		$this->product      = $product;
	}
	public function get_name() {
		return $this->name;
	}
	public function get_quantity() {
		return $this->qty;
	}
	public function get_product_id() {
		return $this->product_id;
	}
	public function get_variation_id() {
		return $this->variation_id;
	}
	public function get_meta( $key ) {
		return $this->meta[ $key ] ?? '';
	}
	public function get_product() {
		return $this->product;
	}
	public function get_subtotal() {
		return 0;
	}
}

/**
 * A day as WooCommerce hands it (WC_DateTime in the site's zone).
 */
class FH_Date {
	public $ymd;
	public function __construct( $ymd ) {
		$this->ymd = $ymd;
	}
	public function date( $format ) {
		return 'Y-m-d' === $format ? $this->ymd : '';
	}
}

/**
 * A refund.
 */
class WC_Order_Refund {
	public $amount;
	public $reason;
	public $date;
	public function __construct( $amount, $reason, $ymd ) {
		$this->amount = $amount;
		$this->reason = $reason;
		$this->date   = new FH_Date( $ymd );
	}
	public function get_amount() {
		return $this->amount;
	}
	public function get_reason() {
		return $this->reason;
	}
	public function get_date_created() {
		return $this->date;
	}
}

/**
 * An order with what the 4x6 invoice reads.
 */
class WC_Order {
	public $id;
	public $number;
	public $items    = array();
	public $status   = 'processing';
	public $meta     = array();
	public $refunds  = array();
	public $refunded = array(); // Item id => qty refunded (negative, as WooCommerce has it).
	public $total    = 0.0;
	public $rows     = array();
	public $note     = '';
	public $payment  = 'PayPal';
	public $date;
	public $billing  = array();
	public $shipping = array();
	public $type     = 'shop_order';
	public $currency = 'USD';
	public $formatted = null; // What get_formatted_order_total( '', false ) gives; null = wc_price( total ).
	public function __construct( $id, $number = '' ) {
		$this->id     = $id;
		$this->number = '' !== $number ? $number : (string) $id;
		$this->date   = new FH_Date( '2026-11-28' );
	}
	public function get_id() {
		return $this->id;
	}
	public function get_type() {
		return $this->type;
	}
	public function get_order_number() {
		return $this->number;
	}
	public function get_date_created() {
		return $this->date;
	}
	public function get_items( $type = 'line_item' ) {
		return 'line_item' === $type ? $this->items : array();
	}
	public function get_qty_refunded_for_item( $item_id, $type = 'line_item' ) {
		return $this->refunded[ $item_id ] ?? 0;
	}
	public function get_meta( $key ) {
		return $this->meta[ $key ] ?? '';
	}
	public function get_status() {
		return $this->status;
	}
	public function has_status( $statuses ) {
		return in_array( $this->status, (array) $statuses, true );
	}
	public function get_total() {
		return $this->total;
	}
	public function get_refunds() {
		return $this->refunds;
	}
	public function get_currency() {
		return $this->currency;
	}
	public function get_formatted_order_total( $tax_display = '', $display_refunded = true ) {
		if ( $display_refunded ) {
			return 'not the one to use: it shows the refunded total crossed out';
		}
		return null !== $this->formatted ? $this->formatted : wc_price( $this->total, array( 'currency' => $this->currency ) );
	}
	public function get_total_refunded() {
		$sum = 0.0;
		foreach ( $this->refunds as $refund ) {
			$sum += (float) $refund->get_amount();
		}
		return $sum;
	}
	public function get_order_item_totals() {
		return $this->rows;
	}
	public function get_customer_note() {
		return $this->note;
	}
	public function get_payment_method_title() {
		return $this->payment;
	}
	public function has_shipping_address() {
		return '' !== ( $this->shipping['address_1'] ?? '' );
	}
	public function __call( $name, $args ) {
		if ( 0 === strpos( $name, 'get_shipping_' ) ) {
			return $this->shipping[ substr( $name, 13 ) ] ?? '';
		}
		if ( 0 === strpos( $name, 'get_billing_' ) ) {
			return $this->billing[ substr( $name, 12 ) ] ?? '';
		}
		throw new \BadMethodCallException( $name );
	}
}

$failures = 0;
$checks   = 0;

function check( $label, $condition, $detail = '' ) {
	global $failures, $checks;
	$checks++;
	if ( $condition ) {
		echo "  ok   $label\n";
		return;
	}
	$failures++;
	echo "  FAIL $label" . ( '' !== (string) $detail ? "\n       $detail" : '' ) . "\n";
}

function shown( $callback ) {
	ob_start();
	call_user_func( $callback );
	return (string) ob_get_clean();
}

/** The WooCommerce totals rows as get_order_item_totals() hands them (HTML values). */
function rows( array $pairs, $total ) {
	$rows = array();
	foreach ( $pairs as $key => $pair ) {
		$rows[ $key ] = array(
			'label' => $pair[0],
			'value' => $pair[1],
		);
	}
	$rows['payment_method'] = array(
		'label' => 'Payment method:',
		'value' => 'PayPal',
	);
	$rows['order_total']    = array(
		'label' => 'Total:',
		'value' => wc_price( $total ),
	);
	return $rows;
}

/** Every text of a document, one string, to look for words in. */
function words( array $doc ) {
	$out = array();
	array_walk_recursive(
		$doc,
		static function ( $value ) use ( &$out ) {
			if ( is_scalar( $value ) ) {
				$out[] = (string) $value;
			}
		}
	);
	return implode( ' | ', $out );
}

// The invented shop: two sticker designs (variations of #300), two EA medications, one FisHotel ships itself.
$GLOBALS['fh_meta'] = array(
	600 => array( '_fishotel_fulfillment' => 'ea', '_fishotel_ea_sku' => 'EA-PZ-1' ),
	700 => array( '_fishotel_fulfillment' => 'ea', '_fishotel_ea_sku' => 'EA-CU-2' ),
	710 => array( '_fishotel_fulfillment' => 'ea', '_fishotel_ea_sku' => 'EA-MX-3' ),
	800 => array( '_fishotel_fulfillment' => 'self' ),
);
$night = new WC_Product( 301, 'Reef Stickers - Night Glow', array( 'attribute_style' => 'Night Glow' ) );
$coral = new WC_Product( 302, 'Reef Stickers - Coral Pop', array( 'attribute_style' => 'Coral Pop' ) );

/** A flagged EA-only order: two meds, a free sticker, two paid stickers. */
function order_mixed() {
	global $night, $coral;
	$order          = new WC_Order( 41234, '41234' );
	$order->meta    = array( Letter::META => 3 );
	$order->items   = array(
		11 => new WC_Order_Item_Product( 'Invented Prazi Powder - 10 g', 2, 600, 601 ),
		12 => new WC_Order_Item_Product( 'Invented Copper Test', 1, 700 ),
		13 => new WC_Order_Item_Product( 'Invented Mixed Remedy', 1, 710 ),
		14 => new WC_Order_Item_Product( 'Reef Stickers - Night Glow', 1, 300, 301, array( '_fh_sticker' => 'free' ), $night ),
		15 => new WC_Order_Item_Product( 'Reef Stickers - Coral Pop', 2, 300, 302, array( '_fh_sticker' => 'extra' ), $coral ),
	);
	$order->total   = 61.97;
	$order->rows    = rows(
		array(
			'cart_subtotal' => array( 'Subtotal:', wc_price( 55.98 ) ),
			'shipping'      => array( 'Shipping:', wc_price( 4.99 ) . '&nbsp;<small class="shipped_via">via Flat rate</small>' ),
			'fee_91'        => array( 'Sticker mailing (sent separately by letter):', wc_price( 1.00 ) ),
		),
		61.97
	);
	$order->shipping = array(
		'first_name' => 'Robin',
		'last_name'  => 'Invented',
		'company'    => '',
		'address_1'  => '742 Sample Lane',
		'address_2'  => 'Apt 3',
		'city'       => 'Testville',
		'state'      => 'OH',
		'postcode'   => '43000',
		'country'    => 'US',
	);
	$order->billing  = array(
		'first_name' => 'Robin',
		'last_name'  => 'Invented',
		'address_1'  => '1 Billing Way',
		'city'       => 'Elsewhere',
		'state'      => 'OH',
		'postcode'   => '43999',
		'country'    => 'US',
	);
	return $order;
}

echo "1. Stickers only\n";
$only        = new WC_Order( 41001 );
$only->meta  = array( Letter::META => 1 );
$only->items = array(
	21 => new WC_Order_Item_Product( 'Reef Stickers - Night Glow', 1, 300, 301, array( '_fh_sticker' => 'free' ), $night ),
);
$only->total    = 0.0;
$only->rows     = rows( array( 'cart_subtotal' => array( 'Subtotal:', wc_price( 0 ) ) ), 0 );
$only->shipping = array(
	'first_name' => 'Sam',
	'last_name'  => 'Placeholder',
	'address_1'  => '9 Example Ct',
	'city'       => 'Mocktown',
	'state'      => 'TX',
	'postcode'   => '75000',
	'country'    => 'US',
);
$doc = Invoice_4x6::document( Invoice_4x6::snapshot( $only ) );
check( 'the top: FisHotel, Invoice, order number and the order date the US way (11-28-26)', 'FisHotel' === $doc['shop'] && 'Invoice' === $doc['title'] && 'Order #41001' === $doc['order'] && '11-28-26' === $doc['date'] );
check( 'ship to: the name and address, one line each, "City, ST ZIP"; no country line for the US', array( 'Sam Placeholder', '9 Example Ct', 'Mocktown, TX 75000' ) === $doc['ship_to'] );
check( 'one group, "In this envelope", with the design\'s name (as the picker names it) and "sticker", marked free, x 1', 1 === count( $doc['groups'] ) && 'In this envelope' === $doc['groups'][0]['title'] && array( 'name' => 'Night Glow sticker (free)', 'qty' => '× 1', 'note' => '' ) === $doc['groups'][0]['lines'][0] );
check( 'no "Shipped separately" group when nothing comes from the supplier', false === strpos( words( $doc ), 'Shipped separately' ) );
check( 'totals: the subtotal, then Total $0.00 in bold; the payment method on its own', array( array( 'label' => 'Subtotal', 'value' => '$0.00', 'strong' => false ), array( 'label' => 'Total', 'value' => '$0.00', 'strong' => true ) ) === $doc['totals'] && 'PayPal' === $doc['payment'] );
check( 'no customer note: no note block', '' === $doc['note'] );
check( 'the closing line for a sticker letter', "Thank you! If your sticker hasn't arrived in 2 weeks, just let us know and we'll send another." === $doc['closing'] );

echo "2. Stickers plus several medications\n";
$doc  = Invoice_4x6::document( Invoice_4x6::snapshot( order_mixed() ) );
$html = Invoice_4x6::html( array( $doc ) );
check( 'two groups: "In this envelope" first, then "Shipped separately from our supplier"', array( 'In this envelope', 'Shipped separately from our supplier' ) === array_column( $doc['groups'], 'title' ) );
check( 'the envelope: both stickers by design name, the free one marked, quantities', array( 'Night Glow sticker (free)', 'Coral Pop sticker' ) === array_column( $doc['groups'][0]['lines'], 'name' ) && array( '× 1', '× 2' ) === array_column( $doc['groups'][0]['lines'], 'qty' ) );
check( 'the supplier: every medication with its name as ordered and its quantity', array( 'Invented Prazi Powder - 10 g', 'Invented Copper Test', 'Invented Mixed Remedy' ) === array_column( $doc['groups'][1]['lines'], 'name' ) && array( '× 2', '× 1', '× 1' ) === array_column( $doc['groups'][1]['lines'], 'qty' ) );
check( 'ship to: the shipping address (not the billing one)', array( 'Robin Invented', '742 Sample Lane', 'Apt 3', 'Testville, OH 43000' ) === $doc['ship_to'] );
check( 'totals as the customer paid them: subtotal, shipping (plain words, no markup, no "via <method>"), the mailing fee, Total', array( 'Subtotal', 'Shipping', 'Sticker mailing (sent separately by letter)', 'Total' ) === array_column( $doc['totals'], 'label' ) && '$4.99' === $doc['totals'][1]['value'] && '$61.97' === $doc['totals'][3]['value'] );
check( 'the payment method is printed under the totals', false !== strpos( $html, '>Payment: PayPal<' ) );
$slow                   = order_mixed();
$slow->rows['shipping'] = array(
	'label' => 'Shipping:',
	'value' => wc_price( 12.50 ) . '&nbsp;<small class="shipped_via">via USPS Priority Mail Express (1-2 business days) to the door</small>',
);
$doc                    = Invoice_4x6::document( Invoice_4x6::snapshot( $slow ) );
check( 'a long shipping method name never pushes the amounts off the label: the amount alone, and the amount column may wrap', '$12.50' === $doc['totals'][1]['value'] && false === strpos( words( $doc ), 'Priority Mail' ) && ! preg_match( '/td\.amt\{[^}]*nowrap/', Invoice_4x6::css() ) );
$taxed            = order_mixed();
$taxed->formatted = wc_price( 42.12 ) . ' <small class="includes_tax">(includes ' . wc_price( 2.87 ) . ' OH Sales Tax)</small>';
$doc              = Invoice_4x6::document( Invoice_4x6::snapshot( $taxed ) );
check( 'prices shown with tax included: the Total keeps WooCommerce\'s "(includes ... tax)" words', array( 'label' => 'Total', 'value' => '$42.12 (includes $2.87 OH Sales Tax)', 'strong' => true ) === end( $doc['totals'] ) );
$taxed->refunds = array( new WC_Order_Refund( 2.12, '', '2026-11-29' ) );
$doc            = Invoice_4x6::document( Invoice_4x6::snapshot( $taxed ) );
check( '... after a refund too: "Total before refunds" keeps them, the net is plain', '$42.12 (includes $2.87 OH Sales Tax)' === $doc['totals'][3]['value'] && 'Total before refunds' === $doc['totals'][3]['label'] && '$59.85' === end( $doc['totals'] )['value'] );
$euro           = order_mixed();
$euro->currency = 'EUR';
$euro->refunds  = array( new WC_Order_Refund( 1.07, '', '2026-11-29' ) );
$doc            = Invoice_4x6::document( Invoice_4x6::snapshot( $euro ) );
check( 'an order in another currency: the Total and the refunds in that currency', '€61.97' === $doc['totals'][3]['value'] && '-€1.07' === $doc['totals'][4]['value'] && '€60.90' === $doc['totals'][5]['value'] );
check( 'the HTML holds every line, escaped, in the 4x6 layout', false !== strpos( $html, 'Invented Prazi Powder - 10 g' ) && false !== strpos( $html, 'Coral Pop sticker' ) && false !== strpos( $html, '$61.97' ) );

echo "3. A refund\n";
$refunded              = order_mixed();
$refunded->refunded    = array( 15 => -1 );
$refunded->refunds     = array( new WC_Order_Refund( 1.07, 'One sticker design was out', '2026-11-29' ) );
$doc                   = Invoice_4x6::document( Invoice_4x6::snapshot( $refunded ) );
$labels                = array_column( $doc['totals'], 'label' );
check( 'a refunded sticker is not in the envelope: what goes in (x 1), and "(1 refunded, not in this envelope)"', '× 1' === $doc['groups'][0]['lines'][1]['qty'] && '(1 refunded, not in this envelope)' === $doc['groups'][0]['lines'][1]['note'] );
$med_back           = order_mixed();
$med_back->refunded = array( 11 => -1, 14 => -1 );
$med_back->refunds  = array( new WC_Order_Refund( 9.99, '', '2026-11-29' ) );
$mdoc               = Invoice_4x6::document( Invoice_4x6::snapshot( $med_back ) );
check( '... every sticker refunded: x 0, said so; a refunded medication says "(1 refunded)" as the letter-size invoice does', '× 0' === $mdoc['groups'][0]['lines'][0]['qty'] && '(1 refunded, not in this envelope)' === $mdoc['groups'][0]['lines'][0]['note'] && '× 2' === $mdoc['groups'][1]['lines'][0]['qty'] && '(1 refunded)' === $mdoc['groups'][1]['lines'][0]['note'] );
check( 'totals: Total before refunds, the refund with its date (US) and reason, Total after refunds (net) in bold', array( 'Subtotal', 'Shipping', 'Sticker mailing (sent separately by letter)', 'Total before refunds', 'Refund 11-29-26 – One sticker design was out', 'Total after refunds' ) === $labels );
check( '... the amounts: $61.97 before, -$1.07 refunded, $60.90 paid', '$61.97' === $doc['totals'][3]['value'] && '-$1.07' === $doc['totals'][4]['value'] && '$60.90' === $doc['totals'][5]['value'] && true === $doc['totals'][5]['strong'] && false === $doc['totals'][3]['strong'] );
$full          = order_mixed();
$full->refunds = array( new WC_Order_Refund( 40.00, '', '2026-11-29' ), new WC_Order_Refund( 21.97, 'Rest of the order', '2026-11-30' ) );
$full->status  = 'refunded';
$doc           = Invoice_4x6::document( Invoice_4x6::snapshot( $full ) );
$labels        = array_column( $doc['totals'], 'label' );
check( 'fully refunded: two refunds listed (one without a reason), "Total after refunds (REFUNDED)" $0.00', in_array( 'Refund 11-29-26', $labels, true ) && in_array( 'Refund 11-30-26 – Rest of the order', $labels, true ) && 'Total after refunds (REFUNDED)' === end( $labels ) && '$0.00' === end( $doc['totals'] )['value'] );
$zero          = order_mixed();
$zero->refunds = array( new WC_Order_Refund( 0, 'restock only', '2026-11-29' ) );
check( 'a refund of $0.00 (a restock): no refund rows, plain Total', 'Total' === end( Invoice_4x6::document( Invoice_4x6::snapshot( $zero ) )['totals'] )['label'] );
$mixed_refunds                = order_mixed();
$mixed_refunds->refunds       = array( new WC_Order_Refund( 0, 'restock only', '2026-11-29' ), new WC_Order_Refund( 1.07, 'out', '2026-11-30' ) );
$mixed_refunds->rows          = array( 'refund_0' => array( 'label' => 'Refund:', 'value' => '-' . wc_price( 1.07 ) ) ) + $mixed_refunds->rows;
$labels                       = array_column( Invoice_4x6::document( Invoice_4x6::snapshot( $mixed_refunds ) )['totals'], 'label' );
check( '... beside a real refund: only the real one is listed; WooCommerce\'s own refund rows are not repeated', array( 'Subtotal', 'Shipping', 'Sticker mailing (sent separately by letter)', 'Total before refunds', 'Refund 11-30-26 – out', 'Total after refunds' ) === $labels );

echo "4. A customer note\n";
$noted       = order_mixed();
$noted->note = "Please send the <b>blue</b> one if you can.\nThanks & cheers!";
$doc         = Invoice_4x6::document( Invoice_4x6::snapshot( $noted ) );
$html        = Invoice_4x6::html( array( $doc ) );
check( 'the note is kept word for word as the customer typed it', "Please send the <b>blue</b> one if you can.\nThanks & cheers!" === $doc['note'] );
check( '... printed escaped, its line break kept, under "Your note"', false !== strpos( $html, 'Your note' ) && false !== strpos( $html, 'Please send the &lt;b&gt;blue&lt;/b&gt; one if you can.<br />' ) && false !== strpos( $html, 'Thanks &amp; cheers!' ) && false === strpos( $html, '<b>blue' ) );

echo "5. A guest order\n";
$guest          = order_mixed();
$guest->number  = '41300';
$guest->shipping = array();
$guest->billing  = array(
	'first_name' => 'Jordan',
	'last_name'  => 'Madeup',
	'company'    => 'Madeup Reef Co',
	'address_1'  => '55 Fictional Blvd',
	'city'       => 'Nowhere',
	'state'      => 'CA',
	'postcode'   => '90000',
	'country'    => 'CA',
);
$doc = Invoice_4x6::document( Invoice_4x6::snapshot( $guest ) );
check( 'no shipping address (a guest who left it blank): the billing address, the company, and the country when it is not the US', array( 'Jordan Madeup', 'Madeup Reef Co', '55 Fictional Blvd', 'Nowhere, CA 90000', 'CA' ) === $doc['ship_to'] );
$nobody          = order_mixed();
$nobody->shipping = array();
$nobody->billing  = array();
check( 'no address at all: one line saying so (never an empty block)', array( 'No address on this order' ) === Invoice_4x6::document( Invoice_4x6::snapshot( $nobody ) )['ship_to'] );

echo "6. A long order flows onto a second page\n";
$long        = order_mixed();
$long->items = array();
for ( $n = 1; $n <= 40; $n++ ) {
	$long->items[ 100 + $n ] = new WC_Order_Item_Product( 'Invented Medication Number ' . $n . ' with a rather long name', 1, 700 );
}
$long->items[200] = new WC_Order_Item_Product( 'Reef Stickers - Night Glow', 1, 300, 301, array( '_fh_sticker' => 'free' ), $night );
$doc              = Invoice_4x6::document( Invoice_4x6::snapshot( $long ) );
$html             = Invoice_4x6::html( array( $doc ) );
check( 'all 41 lines are on the invoice: nothing cut, nothing summed up', 40 === count( $doc['groups'][1]['lines'] ) && 41 === substr_count( $html, '<tr class="line">' ) && false !== strpos( $html, 'Invented Medication Number 40 with a rather long name' ) );
check( 'the page is 4x6 (288 x 432 points) and the print never shrinks to fit: body 11pt, headings larger, nothing below 10pt', array( 0, 0, 288, 432 ) === Invoice_4x6::PAPER && false !== strpos( $html, 'body{font-family:"DejaVu Sans",sans-serif;font-size:11pt' ) && ! preg_match( '/font-size:\s*([0-9.]+)pt/', preg_replace( '/font-size:\s*(1[0-9]|[2-9][0-9])(\.[0-9]+)?pt/', '', $html ) ) && false === strpos( $html, 'shrink' ) );
check( 'a line, the totals and a piece of the note never split across pages; black only (no grey, no colour)', false !== strpos( $html, 'tr{page-break-inside:avoid}' ) && ! preg_match( '/#(?!000\b|000000\b|fff\b|ffffff\b)[0-9a-f]{3,6}\b|rgb|grey|gray|opacity/i', Invoice_4x6::css() ) && false === strpos( $html, 'style=' ) );
check( 'every label of the order says whose it is: the "Order #41234" line heads the table that holds the rest, so it is printed again at the top of each next label', 1 === preg_match( '#<table class="body"><thead><tr><th colspan="2">.*Order \#41234.*</th></tr></thead><tbody>.*Invented Medication Number 40 .*</tbody></table>#s', $html ) );
check( '... a group\'s heading is never left alone at the foot of a label: it shares its row with the group\'s first line', 1 === preg_match( '#<tr class="grp"><td colspan="2"><div class="h">Shipped separately from our supplier</div><table class="lines"><tr class="line"><td class="name">Invented Medication Number 1 #', $html ) );
check( '... the totals, the payment method and the closing line stay together on one label (one row)', 1 === preg_match( '#<tr class="end"><td colspan="2"><div class="h">Totals</div><table class="totals">.*?</table><p class="pay">Payment: PayPal</p><p class="thanks">Thank you!#s', $html ) );
$chatty       = order_mixed();
$chatty->note = "First line of a note.\n" . str_repeat( 'A long note that goes on and on, ', 90 ) . 'THE END';
$cdoc         = Invoice_4x6::document( Invoice_4x6::snapshot( $chatty ) );
$chtml        = Invoice_4x6::html( array( $cdoc ) );
preg_match_all( '#<div class="note[^"]*">(.*?)</div>#s', $chtml, $pieces );
$longest = max( array_map( 'strlen', $pieces[1] ) );
check( 'a long customer note: printed whole, in pieces small enough for a label (a piece taller than a label would be cut off)', count( $pieces[1] ) > 3 && $longest < 700 && false !== strpos( $chtml, 'First line of a note.' ) && false !== strpos( $chtml, 'THE END</div><p class="thanks">' ) && 90 === substr_count( preg_replace( '/\s+/', ' ', strip_tags( str_replace( '</div>', ' ', $chtml ) ) ), 'A long note that goes on and on,' ) && 1 === substr_count( $chtml, 'Your note' ) );
check( '... the closing line shares a row with the note\'s last piece (never alone on a label)', 1 === preg_match( '#<tr class="end"><td colspan="2"><div class="note last">[^<]*THE END</div><p class="thanks">#', $chtml ) );
check( 'the pieces of a note split at spaces (a word longer than a piece is cut): word_pieces()', array( 'aaa bbb', 'ccc' ) === Invoice_4x6::word_pieces( 'aaa bbb ccc', 8 ) && array( 'xxxx', 'xxxx', 'xx' ) === Invoice_4x6::word_pieces( str_repeat( 'x', 10 ), 4 ) && array( 'éé', 'é' ) === Invoice_4x6::word_pieces( 'ééé', 2 ) && array( '' ) === Invoice_4x6::word_pieces( '', 5 ) );
$two  = Invoice_4x6::html( array( Invoice_4x6::document( Invoice_4x6::snapshot( order_mixed() ) ), $doc ) );
check( 'two orders in one file: the second starts on a new page', 2 === substr_count( $two, '<div class="order' ) && 1 === substr_count( $two, 'class="order next"' ) && false !== strpos( $two, '.next{page-break-before:always}' ) && 2 === substr_count( $two, '<thead>' ) );
$pdf = Invoice_4x6::render_pdf( '<p>x</p>' );
check( 'the PDF maker never fetches anything from outside, runs no code from the page, and is given the 4x6 paper', '%PDF-1.7 stand-in' === $pdf && false === \Dompdf\Dompdf::$last['isRemoteEnabled'] && false === \Dompdf\Dompdf::$last['isPhpEnabled'] && false === \Dompdf\Dompdf::$last['isJavascriptEnabled'] && array( Invoice_4x6::PAPER, 'portrait' ) === \Dompdf\Dompdf::$last['paper'] );

echo "7. Not a sticker letter (any order the owner picks)\n";
$fish          = order_mixed();
$fish->meta    = array();
$fish->items[] = new WC_Order_Item_Product( 'Invented Net', 1, 800 );
$doc           = Invoice_4x6::document( Invoice_4x6::snapshot( $fish ) );
check( 'what FisHotel ships is "Shipped from FisHotel" (no envelope), the medications still "Shipped separately from our supplier"', array( 'Shipped from FisHotel', 'Shipped separately from our supplier' ) === array_column( $doc['groups'], 'title' ) && in_array( 'Invented Net', array_column( $doc['groups'][0]['lines'], 'name' ), true ) );
check( '... and a plain thank-you', 'Thank you for your order!' === $doc['closing'] );

echo "8. File names (the Print Watcher prints RX106HD_ on the label printer)\n";
check( 'one order: RX106HD_sticker_41234.pdf', 'RX106HD_sticker_41234.pdf' === Invoice_4x6::file_name( array( '41234' ) ) );
check( 'several: RX106HD_sticker_<first>-<last>.pdf', 'RX106HD_sticker_41001-41300.pdf' === Invoice_4x6::file_name( array( '41001', '41234', '41300' ) ) );
check( 'an order number with odd characters keeps only letters, digits and dashes', 'RX106HD_sticker_FH-12-34.pdf' === Invoice_4x6::file_name( array( 'FH 12/34' ) ) );
check( 'nothing: still a name the printer takes', 'RX106HD_sticker.pdf' === Invoice_4x6::file_name( array() ) );

echo "9. Who may print, and the link's nonce\n";
$GLOBALS['fh_orders'] = array(
	41234 => order_mixed(),
	41001 => $only,
	41300 => $guest,
);
$GLOBALS['fh_orders'][41300]->id = 41300;
$url = Invoice_4x6::download_url( array( 41300, 41234 ) );
check( 'the link: admin-post, the orders oldest first, a nonce for exactly those orders', 0 === strpos( $url, 'https://example.test/wp-admin/admin-post.php?action=fishotel_sticker_invoice&orders=41234%2C41300&_wpnonce=' ) );
parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $query );
$GLOBALS['fh_caps'] = array();
$answer             = Invoice_Screens::answer( $query );
check( 'without "edit shop orders": refused (403), no file', 403 === $answer['status'] && ! isset( $answer['file'] ) );
$GLOBALS['fh_caps'] = array( 'edit_shop_orders' );
$bad                = $query;
$bad['_wpnonce']    = 'nope';
check( 'a wrong nonce: refused, in plain words', 403 === Invoice_Screens::answer( $bad )['status'] && false !== strpos( Invoice_Screens::answer( $bad )['message'], 'reload' ) );
$swapped           = $query;
$swapped['orders'] = '41234,41001';
check( 'the nonce of other orders: refused (a link cannot be turned to another order)', 403 === Invoice_Screens::answer( $swapped )['status'] );
Invoice_Screens::$maker = static function ( $html ) {
	return '%PDF-1.7 stand-in ' . strlen( $html );
};
$answer = Invoice_Screens::answer( $query );
check( 'allowed: the PDF, named RX106HD_sticker_41234-41300.pdf', 200 === $answer['status'] && 'RX106HD_sticker_41234-41300.pdf' === $answer['file'] && 0 === strpos( $answer['body'], '%PDF' ) );
$one    = array();
parse_str( (string) parse_url( Invoice_4x6::download_url( array( 41234 ) ), PHP_URL_QUERY ), $one );
check( 'one order: RX106HD_sticker_41234.pdf', 'RX106HD_sticker_41234.pdf' === Invoice_Screens::answer( $one )['file'] );
$gone   = array();
parse_str( (string) parse_url( Invoice_4x6::download_url( array( 99999 ) ), PHP_URL_QUERY ), $gone );
check( 'an order that is not there: 404, in plain words', 404 === Invoice_Screens::answer( $gone )['status'] );
$refund_post                = order_mixed();
$refund_post->type          = 'shop_order_refund';
$GLOBALS['fh_orders'][55]   = $refund_post;
$not_order                  = array();
parse_str( (string) parse_url( Invoice_4x6::download_url( array( 55 ) ), PHP_URL_QUERY ), $not_order );
check( 'a refund (not an order) asked for by its id: nothing to print (404)', 404 === Invoice_Screens::answer( $not_order )['status'] );
unset( $GLOBALS['fh_orders'][55] );
Invoice_Screens::$maker = static function () {
	return null;
};
check( 'no PDF maker on the site: says so (500), no empty file', 500 === Invoice_Screens::answer( $query )['status'] && false !== strpos( Invoice_Screens::answer( $query )['message'], 'PDF' ) );
Invoice_Screens::$maker = static function ( $html ) {
	return '%PDF-1.7 stand-in';
};
$many = array();
for ( $n = 1; $n <= 60; $n++ ) {
	$many[] = $n;
}
$big = array();
parse_str( (string) parse_url( Invoice_4x6::download_url( $many ), PHP_URL_QUERY ), $big );
check( 'more than 50 orders at once: refused with how many may go (no half-made file)', 400 === Invoice_Screens::answer( $big )['status'] && false !== strpos( Invoice_Screens::answer( $big )['message'], '50' ) );
check( 'ids are whole numbers, each once, oldest first; nonsense is dropped', array( 3, 7, 12 ) === Invoice_4x6::parse_ids( '12,7,x,3,7,-4,0' ) && array() === Invoice_4x6::parse_ids( array( 'a' ) ) );

echo "10. The order screen's box, the order action, the bulk action\n";
Invoice_Screens::register();
foreach ( array( 'admin_post_fishotel_sticker_invoice', 'add_meta_boxes', 'woocommerce_order_actions', 'woocommerce_order_action_fishotel_sticker_invoice', 'bulk_actions-edit-shop_order', 'bulk_actions-woocommerce_page_wc-orders', 'handle_bulk_actions-edit-shop_order', 'handle_bulk_actions-woocommerce_page_wc-orders', 'admin_notices', 'admin_enqueue_scripts' ) as $hook ) {
	check( "hooked: $hook", ! empty( $GLOBALS['fh_hooks'][ $hook ] ) );
}
$GLOBALS['fh_boxes'] = array();
Invoice_Screens::add_box( 'shop_order', order_mixed() );
check( 'a flagged order (legacy screen): a "Sticker letter" box on the side, high', 1 === count( $GLOBALS['fh_boxes'] ) && 'fishotel-sticker-4x6' === $GLOBALS['fh_boxes'][0]['id'] && 'side' === $GLOBALS['fh_boxes'][0]['context'] && 'high' === $GLOBALS['fh_boxes'][0]['priority'] && 'Sticker letter' === $GLOBALS['fh_boxes'][0]['title'] );
$GLOBALS['fh_boxes'] = array();
Invoice_Screens::add_box( 'woocommerce_page_wc-orders', order_mixed() );
check( '... the HPOS screen too', 1 === count( $GLOBALS['fh_boxes'] ) );
$GLOBALS['fh_boxes'] = array();
Invoice_Screens::add_box( 'shop_order', $fish );
Invoice_Screens::add_box( 'product', order_mixed() );
check( 'an order without a sticker letter, or another screen: no box', array() === $GLOBALS['fh_boxes'] );
$GLOBALS['fh_caps'] = array();
Invoice_Screens::add_box( 'shop_order', order_mixed() );
check( '... nor for someone who may not edit orders', array() === $GLOBALS['fh_boxes'] );
$GLOBALS['fh_caps'] = array( 'edit_shop_orders' );
$box = shown(
	static function () {
		Invoice_Screens::render_box( order_mixed() );
	}
);
check( 'the box: how many stickers, one "Print 4x6 invoice" button to the file, and what happens to it in plain words (the Print Watcher\'s folder chosen on Ship Day, else Downloads)', false !== strpos( $box, '3 stickers to mail by letter' ) && false !== strpos( $box, '>Print 4x6 invoice</a>' ) && false !== strpos( $box, 'admin-post.php?action=fishotel_sticker_invoice&amp;orders=41234&amp;_wpnonce=' ) && false !== strpos( $box, 'RX106HD_sticker_41234.pdf' ) && false !== strpos( $box, 'Ship Day' ) && false !== strpos( $box, 'Downloads' ) );
$GLOBALS['fh_options']                   = array( 'fst_db_version' => '1.5.0' );
$GLOBALS['fh_letters'][41234]            = array( array( 'state' => 'active', 'mailed_at' => '2026-11-30 10:00:00' ) );
\FisHotel\Misc\ShipTracker_Letters::forget();
$box = shown(
	static function () {
		Invoice_Screens::render_box( order_mixed() );
	}
);
check( 'once ShipTracker 1.10.0 marks the letter mailed, the box says so (the button stays, for a reprint)', false !== strpos( $box, '3 stickers, mailed by letter.' ) && false === strpos( $box, 'to mail by letter' ) && false !== strpos( $box, '>Print 4x6 invoice</a>' ) );
$GLOBALS['fh_options'] = array();
$GLOBALS['fh_letters'] = array();
\FisHotel\Misc\ShipTracker_Letters::forget();
check( 'order actions: "Print 4x6 invoice" for ANY order', array( 'x' => 'X', 'fishotel_sticker_invoice' => 'Print 4x6 invoice' ) === Invoice_Screens::order_actions( array( 'x' => 'X' ), $fish ) );
$GLOBALS['fh_caps'] = array();
check( '... not for someone who may not edit orders', array( 'x' => 'X' ) === Invoice_Screens::order_actions( array( 'x' => 'X' ), $fish ) );
$GLOBALS['fh_caps'] = array( 'edit_shop_orders' );
$GLOBALS['fh_caps'] = array();
Invoice_Screens::order_action( order_mixed() );
check( 'the order action, for someone who may not edit orders: nothing to print', array() === $GLOBALS['fh_transients'] );
$GLOBALS['fh_caps'] = array( 'edit_shop_orders' );
Invoice_Screens::order_action( order_mixed() );
check( 'the order action (when the order is saved with it): the order to print is kept for this person, not put in the address', array( 'fh_sticker_4x6_1' => 41234 ) === $GLOBALS['fh_transients'] );
$GLOBALS['fh_caps'] = array();
check( '... the next screen shows nothing to someone who may not edit orders', '' === shown( array( Invoice_Screens::class, 'notice' ) ) );
$GLOBALS['fh_caps'] = array( 'edit_shop_orders' );
$notice             = shown( array( Invoice_Screens::class, 'notice' ) );
check( '... the screen the save lands on starts the file once it has loaded and offers the link again', false !== strpos( $notice, 'The 4x6 invoice of order #41234' ) && false !== strpos( $notice, 'RX106HD_sticker_41234.pdf' ) && false !== strpos( $notice, 'orders=41234&amp;_wpnonce=' ) && false !== strpos( $notice, 'addEventListener("load"' ) && false !== strpos( $notice, 'i.src=a.href' ) && false !== strpos( $notice, 'FisHotelSticker4x6' ) );
check( '... once only (a reload does not print again)', '' === shown( array( Invoice_Screens::class, 'notice' ) ) && array() === $GLOBALS['fh_transients'] );
$_GET['fh_sticker_4x6'] = '41234';
check( 'a made-up address with ?fh_sticker_4x6=<order> starts nothing (the order is never read from the address)', '' === shown( array( Invoice_Screens::class, 'notice' ) ) );
unset( $_GET['fh_sticker_4x6'] );
check( 'bulk actions: "Print 4x6 invoice" in the orders list (legacy and HPOS)', 'Print 4x6 invoice' === Invoice_Screens::bulk_actions( array() )['fishotel_sticker_invoice'] );
$to = Invoice_Screens::bulk_target( 'https://example.test/list', 'fishotel_sticker_invoice', array( 41300, 41001, 41234 ) );
check( 'bulk: the orders picked go to ONE download, oldest first', 0 === strpos( $to, 'https://example.test/wp-admin/admin-post.php?action=fishotel_sticker_invoice&orders=41001%2C41234%2C41300&_wpnonce=' ) );
check( 'bulk: another action is left alone', 'https://example.test/list' === Invoice_Screens::bulk_target( 'https://example.test/list', 'mark_completed', array( 1 ) ) );
$to = Invoice_Screens::bulk_target( 'https://example.test/list', 'fishotel_sticker_invoice', $many );
check( 'bulk: more than 50 picked: back to the list with a message, nothing printed', false !== strpos( $to, 'fh_sticker_4x6_many=60' ) );
$GLOBALS['fh_caps'] = array();
check( 'bulk_handle() hands any other action back as it came (the download itself is a redirect and exit)', 'https://example.test/list' === Invoice_Screens::bulk_handle( 'https://example.test/list', 'mark_completed', array( 1 ) ) );
check( 'bulk: someone who may not edit orders gets nothing', 'https://example.test/list' === Invoice_Screens::bulk_target( 'https://example.test/list', 'fishotel_sticker_invoice', array( 1 ) ) );
$GLOBALS['fh_caps'] = array( 'edit_shop_orders' );

echo "11. The Today line: a link beside each order\n";
$line = Letter::today_line(
	array(
		array( 'number' => '41001', 'count' => 1, 'print_url' => 'https://example.test/p1' ),
		array( 'number' => '41234', 'count' => 3, 'print_url' => 'https://example.test/p2' ),
	),
	'u'
);
check( 'the text and its link as before', 'Stickers to mail by letter: #41001 (1), #41234 (3)' === $line['text'] && 'u' === $line['url'] );
check( 'beside it, one "4x6 invoice" link per order named', array( array( 'text' => '4x6 invoice #41001', 'url' => 'https://example.test/p1' ), array( 'text' => '4x6 invoice #41234', 'url' => 'https://example.test/p2' ) ) === $line['links'] );
$fh_rows = array();
for ( $n = 1; $n <= 30; $n++ ) {
	$fh_rows[] = array( 'number' => (string) ( 50000 + $n ), 'count' => 2, 'print_url' => 'https://example.test/p' . $n );
}
$line = Letter::today_line( $fh_rows, 'u' );
check( 'a long line names only the first orders: a link for each order it names, no more', count( $line['links'] ) === preg_match_all( '/#5\d{4} \(2\)/', $line['text'] ) && count( $line['links'] ) < 30 && '4x6 invoice #50001' === $line['links'][0]['text'] );
check( 'rows without a print link (as before): no links key at all', ! array_key_exists( 'links', Letter::today_line( array( array( 'number' => '1', 'count' => 1 ) ), 'u' ) ) );

echo "12. Its place beside ShipTracker's letter box (Edit screens)\n";
check( 'right under ShipTracker\'s USPS Letter Tracking', 'woocommerce-order-actions,fst-letter,fishotel-sticker-4x6,fst-pickup' === Layouts::with_box( array( 'side' => 'woocommerce-order-actions,fst-letter,fst-pickup' ), 'fishotel-sticker-4x6', array( 'fst-letter', 'woocommerce-order-actions' ) )['side'] );
check( 'no letter box named: right under Order actions', 'woocommerce-order-actions,fishotel-sticker-4x6,x' === Layouts::with_box( array( 'side' => 'woocommerce-order-actions,x' ), 'fishotel-sticker-4x6', array( 'fst-letter', 'woocommerce-order-actions' ) )['side'] );
check( 'already placed (the person dragged it): left where it is', array( 'side' => 'a', 'normal' => 'fishotel-sticker-4x6' ) === Layouts::with_box( array( 'side' => 'a', 'normal' => 'fishotel-sticker-4x6' ), 'fishotel-sticker-4x6', array( 'fst-letter' ) ) );
check( 'nothing stored, or nonsense: handed back', false === Layouts::with_box( false, 'b', array() ) && array( 'normal' => 'x' ) === Layouts::with_box( array( 'normal' => 'x' ), 'b', array() ) );

echo "13. Straight to the Print Watcher (its script, where it is loaded)\n";
$GLOBALS['fh_scripts'] = array();
$GLOBALS['fh_inline']  = array();
$GLOBALS['fh_screen']  = null;
function wp_register_script( $handle, $src, $deps = array(), $ver = false, $footer = false ) {
	$GLOBALS['fh_scripts'][ $handle ] = compact( 'src', 'deps', 'ver' ) + array( 'enqueued' => false );
}
function wp_enqueue_script( $handle, $src = '', $deps = array(), $ver = false, $footer = false ) {
	$GLOBALS['fh_scripts'][ $handle ] = compact( 'src', 'deps', 'ver' ) + array( 'enqueued' => true );
}
function wp_add_inline_script( $handle, $data, $position = 'after' ) {
	$GLOBALS['fh_inline'][ $handle ][] = $data;
}
function wp_json_encode( $data ) {
	return json_encode( $data );
}
function wp_unslash( $value ) {
	return $value;
}
function get_current_screen() {
	return $GLOBALS['fh_screen'];
}
function plugins_url( $path, $file ) {
	return 'https://example.test/wp-content/plugins/' . basename( dirname( $file ) ) . '/' . $path;
}
/** Run enqueue() on a screen; what was loaded. */
function loaded( $hook, $screen_id, array $get = array() ) {
	$GLOBALS['fh_scripts'] = array();
	$GLOBALS['fh_inline']  = array();
	$GLOBALS['fh_screen']  = (object) array( 'id' => $screen_id );
	$_GET                  = $get;
	Invoice_Screens::enqueue( $hook );
	$_GET = array();
	return $GLOBALS['fh_scripts'];
}
check( 'the pages with a print link load the script: the order screens (legacy, HPOS), the orders lists, the Today page, the dashboard (its Today box)', isset( loaded( 'post.php', 'shop_order', array( 'post' => '41234' ) )['fishotel-sticker-4x6'] ) && isset( loaded( 'woocommerce_page_wc-orders', 'woocommerce_page_wc-orders' )['fishotel-sticker-4x6'] ) && isset( loaded( 'edit.php', 'edit-shop_order' )['fishotel-sticker-4x6'] ) && isset( loaded( 'woocommerce_page_fishotel-misc-today', 'woocommerce_page_fishotel-misc-today' )['fishotel-sticker-4x6'] ) && isset( loaded( 'index.php', 'dashboard' )['fishotel-sticker-4x6'] ) );
check( '... no other page', array() === loaded( 'edit.php', 'edit-product' ) && array() === loaded( 'post.php', 'product', array( 'post' => '5' ) ) );
$GLOBALS['fh_caps'] = array();
check( '... and not for someone who may not edit orders', array() === loaded( 'index.php', 'dashboard' ) );
$GLOBALS['fh_caps'] = array( 'edit_shop_orders' );
$got = loaded( 'index.php', 'dashboard' );
check( 'without Batch Manager\'s Print Watcher script on the site: only this script (a click downloads the file, as before)', array( 'fishotel-sticker-4x6' ) === array_keys( $got ) && array() === $got['fishotel-sticker-4x6']['deps'] && false !== strpos( $got['fishotel-sticker-4x6']['src'], 'sticker-giveaway/js/invoice-4x6.js' ) );
$fh_batch = sys_get_temp_dir() . '/fh-batch-' . getmypid() . '/fishotel-batch-manager';
@mkdir( $fh_batch . '/assists/ship-day', 0777, true );
file_put_contents( $fh_batch . '/assists/ship-day/print-watcher.js', '/* stand-in */' );
define( 'FISHOTEL_PLUGIN_FILE', $fh_batch . '/fishotel-batch-manager.php' );
define( 'FISHOTEL_VERSION', '10.38' );
$got = loaded( 'index.php', 'dashboard' );
check( 'with Batch Manager 10.36 or later: its own Print Watcher script (the same one Ship Day uses, under its own name) comes first', isset( $got['fishotel-ship-day-print-watcher'] ) && 'https://example.test/wp-content/plugins/fishotel-batch-manager/assists/ship-day/print-watcher.js' === $got['fishotel-ship-day-print-watcher']['src'] && '10.38' === $got['fishotel-ship-day-print-watcher']['ver'] && array( 'fishotel-ship-day-print-watcher' ) === $got['fishotel-sticker-4x6']['deps'] );
loaded( 'post.php', 'shop_order', array( 'post' => '41234', 'action' => 'edit' ) );
$inline = implode( '', $GLOBALS['fh_inline']['fishotel-sticker-4x6'] ?? array() );
check( 'on an order screen the script is given that order\'s print link (for "Print 4x6 invoice" in Order actions)', false !== strpos( $inline, 'FisHotelSticker4x6Order' ) && false !== strpos( $inline, 'orders=41234' ) );
loaded( 'woocommerce_page_wc-orders', 'woocommerce_page_wc-orders', array( 'action' => 'edit', 'id' => '41001' ) );
$inline = implode( '', $GLOBALS['fh_inline']['fishotel-sticker-4x6'] ?? array() );
check( '... the HPOS order screen too; the orders list gets none', false !== strpos( $inline, 'orders=41001' ) && array() === ( loaded( 'woocommerce_page_wc-orders', 'woocommerce_page_wc-orders' ) && empty( $GLOBALS['fh_inline'] ) ? array() : array( 1 ) ) );
@unlink( $fh_batch . '/assists/ship-day/print-watcher.js' );

echo "\n" . ( $failures ? "$failures of $checks checks FAILED\n" : "All $checks checks passed\n" );
exit( $failures ? 1 : 0 );
