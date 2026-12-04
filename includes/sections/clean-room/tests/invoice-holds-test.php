<?php
/**
 * Fish on a published, unpaid invoice (Invoices section) are HELD for that
 * invoice, never "ready": the one rule (Reserve::state()) counts them with
 * the reserved fish, so every screen that reads it agrees — the Board's
 * tank cards (badge ON INVOICE (UNPAID), a tinted row, a tag that names the
 * customer and links the invoice), its counters, the Stays tab, the Front
 * Desk / Shop App phone and the product screen's "Clean room" box. Once
 * the invoice is paid, its order reserves the fish as before (RESERVED) and
 * the hold is gone; an order On hold for it holds the fish once, never
 * twice. Trashed, withdrawn and draft invoices hold nothing, and nothing is
 * stored for a hold, so nothing needs cleaning up. The stock warning only
 * shows when the numbers still disagree, in plain words with what to do —
 * a fish logged as this one until it is identified still warns.
 * Shop stock is never written.
 *
 * Invented fish and customers. No WordPress, no WooCommerce, no database:
 * the in-memory store, the stand-in shop, and the Invoices lookup given by
 * the filter `fishotel_cleanroom_invoice_holds` (the real lookup is tested
 * in includes/sections/invoices/tests/stay-holds-test.php).
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/invoice-holds-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/fake-shop-orders.php';

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Board_Lines;
use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Reserve;
use FisHotel\Misc\Sections\Clean_Room\Reserve_Shop;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Ship_Lines;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

if ( ! function_exists( 'esc_html_e' ) ) {
	function esc_html_e( $text, $domain = null ) {
		echo esc_html( $text );
	}
}
if ( ! function_exists( 'esc_attr_e' ) ) {
	function esc_attr_e( $text, $domain = null ) {
		echo esc_attr( $text );
	}
}
if ( ! function_exists( 'esc_textarea' ) ) {
	function esc_textarea( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}
function ih_form_attribute( $name, $a, $b, $echo ) {
	$out = (string) $a === (string) $b ? ' ' . $name . '="' . $name . '"' : '';
	if ( $echo ) {
		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed attribute.
	}
	return $out;
}
if ( ! function_exists( 'selected' ) ) {
	function selected( $a, $b = true, $echo = true ) {
		return ih_form_attribute( 'selected', $a, $b, $echo );
	}
}
if ( ! function_exists( 'checked' ) ) {
	function checked( $a, $b = true, $echo = true ) {
		return ih_form_attribute( 'checked', $a, $b, $echo );
	}
}
if ( ! function_exists( 'disabled' ) ) {
	function disabled( $a, $b = true, $echo = true ) {
		return ih_form_attribute( 'disabled', $a, $b, $echo );
	}
}
if ( ! function_exists( 'wp_nonce_field' ) ) {
	function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $echo = true ) {
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( wp_create_nonce( $action ) ) . '">';
	}
}

$now = 1800000000;

/** A cleared group in clean water, as the Board hydrates it. */
function ih_stay( array $more = array() ) {
	// Where it stands, unless the test says: finished with quarantine = a Clean Room tank, in QT = a Spa tank.
	// "Ready" asks for the Clean Room too (Reserve::sellable()).
	if ( ! array_key_exists( 'area', $more ) && ! array_key_exists( 'stand_area', $more ) ) {
		$more['area'] = 'in_qt' === ( $more['status'] ?? 'cleared' ) ? 'spa' : 'clean';
	}
	return array_merge(
		array(
			'id'              => 1,
			'species'         => 'Invented Coralfish',
			'product_id'      => 0,
			'qty_arrived'     => 1,
			'day'             => 32,
			'checkin_date'    => '2026-11-01',
			'cleared_date'    => '2026-11-16',
			'status'          => 'cleared',
			'state_label'     => 'cleared',
			'sale_ready'      => false,
			'qty_live'        => 1,
			'reserved'        => 0,
			'reserved_orders' => array(),
			'reserved_holds'  => array(),
		),
		$more
	);
}

/** One invoice holding fish of a group, as Reserve_Shop::invoice_holds() hands them on. */
function ih_inv( $stay, $invoice, $qty, $who, $date = '2026-12-01' ) {
	return array(
		'stay_id'    => (int) $stay,
		'invoice_id' => (int) $invoice,
		'qty'        => (int) $qty,
		'who'        => (string) $who,
		'date'       => (string) $date,
		'url'        => 'https://example.test/wp-admin/admin.php?page=fishotel-misc-invoices&view=invoice&id=' . (int) $invoice,
	);
}

/** A group carrying invoice holds the way with_counts() gives them. */
function ih_held( array $stay, array $rows ) {
	$base = array();
	if ( ! empty( $stay['reserved'] ) ) { // Reserved for an order (paid): the count Reserve_Shop::ensure() would give.
		$base[ (int) $stay['id'] ] = array(
			'qty'    => (int) $stay['reserved'],
			'orders' => (array) ( $stay['reserved_orders'] ?? array() ),
			'holds'  => array(),
		);
	}
	$counts = method_exists( Reserve::class, 'with_invoice_holds' ) ? Reserve::with_invoice_holds( $base, $rows ) : $base;
	$out    = Reserve::with_counts( array( $stay ), $counts );
	return $out[0];
}

function ih_state( array $stay ) {
	$s = Reserve::state( $stay );
	return array( $s['key'], $s['invoiced'] ?? null, $s['free'] );
}

/** The first badge of some HTML: its CSS key and its words. */
function ih_badge( $html ) {
	return preg_match( '/class="fh-cr-badge fh-cr-badge--([a-z_]+)">([^<]*)</', (string) $html, $m ) ? array( $m[1], $m[2] ) : array( '', '' );
}

/* ------------------------------------------------------------------ */
echo "1. The rule: a fish on an unpaid invoice is held, not ready\n";

// Like the coralfish: 1 fish for sale, on a published invoice not paid yet, shop stock 0.
$cf = ih_held( ih_stay( array( 'id' => 11, 'sale_ready' => true ) ), array( ih_inv( 11, 501, 1, 'Maria Testwell' ) ) );
check_same( 'a group of 1 on an unpaid invoice, for sale: ON INVOICE (not READY), nothing free', array( 'invoiced', 1, 0 ), ih_state( $cf ) );
check_same( '… its badge says it, in words', array( 'invoiced', 'on invoice (unpaid)' ), ih_badge( Admin::badge_html( $cf ) ) );
check_same( '… no fish ready (none to sell, none to hold by hand)', 0, Reserve::ready( $cf ) );
// Like the goby: not for sale yet.
$gb = ih_held( ih_stay( array( 'id' => 12, 'species' => 'Invented Goby' ) ), array( ih_inv( 12, 502, 1, 'Otto Samplefin' ) ) );
check_same( 'not for sale yet, on an unpaid invoice: ON INVOICE too (not CLEARED)', array( 'invoiced', 1, 0 ), ih_state( $gb ) );
// Like the cleaner wrasse: a group of 2, 1 on the invoice, 1 for sale.
$cw = ih_held( ih_stay( array( 'id' => 13, 'species' => 'Invented Cleaner Wrasse', 'sale_ready' => true, 'qty_live' => 2, 'qty_arrived' => 2 ) ), array( ih_inv( 13, 503, 1, 'Maria Testwell' ) ) );
check_same( 'a group of 2 with 1 on the invoice and 1 for sale: still READY, 1 held, 1 free', array( 'ready', 1, 1 ), ih_state( $cw ) );
check_same( '… 1 ready (the other is held for the invoice)', 1, Reserve::ready( $cw ) );
check( '… its badge READY with a second, smaller ON INVOICE (UNPAID) badge beside it', 'ready' === ih_badge( Admin::badge_html( $cw ) )[0] && false !== strpos( Admin::badge_html( $cw ), 'fh-cr-badge--invoiced fh-cr-badge--second">on invoice (unpaid)<' ) );
check_same( '… its words: "1 ready"', '1 ready', Reserve::stage_text( $cw, $now ) );
// The tag that names the customer and links the invoice.
$tags = method_exists( Reserve::class, 'invoice_texts' ) ? Reserve::invoice_texts( $cf ) : array();
check_same( 'the tag: "1 held for Maria Testwell\'s invoice (12/1/26), not paid yet", linked to that invoice', array( array( 'text' => "1 held for Maria Testwell's invoice (12/1/26), not paid yet", 'url' => 'https://example.test/wp-admin/admin.php?page=fishotel-misc-invoices&view=invoice&id=501' ) ), $tags );
$two = ih_held( ih_stay( array( 'id' => 14, 'qty_live' => 3, 'sale_ready' => true ) ), array( ih_inv( 14, 504, 2, 'Otto Samplefin', '2026-11-28' ), ih_inv( 14, 505, 1, 'Maria Testwell' ) ) );
check_same( 'two invoices on the same group: each its own tag, the fish summed (3 of 3 held)', array( array( "2 held for Otto Samplefin's invoice (11/28/26), not paid yet", "1 held for Maria Testwell's invoice (12/1/26), not paid yet" ), 'invoiced', 3 ), array( array_column( method_exists( Reserve::class, 'invoice_texts' ) ? Reserve::invoice_texts( $two ) : array(), 'text' ), ih_state( $two )[0], ih_state( $two )[1] ) );
$admin_html = method_exists( Admin::class, 'invoice_html' ) ? Admin::invoice_html( $cf ) : '';
check( 'the tag as HTML: a link to the invoice, in its own colour', 1 === preg_match( '#<a class="fh-cr-oninvoice" href="https://example.test/wp-admin/admin.php\?page=fishotel-misc-invoices&(?:amp;|\#038;)?view=invoice&(?:amp;|\#038;)?id=501">1 held for Maria Testwell&\#039;s invoice \(12/1/26\), not paid yet</a>#', $admin_html ) );
check_same( 'more on the invoice than alive (a loss after it was invoiced): held = the fish alive', array( 'invoiced', 1, 0 ), ih_state( ih_held( ih_stay( array( 'id' => 15 ) ), array( ih_inv( 15, 506, 3, 'Otto Samplefin' ) ) ) ) );
check_same( 'a group nothing is invoiced from: as before (CLEARED, nothing held, no tag)', array( array( 'cleared', 0, 1 ), array() ), array( ih_state( ih_held( ih_stay( array( 'id' => 16 ) ), array() ) ), method_exists( Reserve::class, 'invoice_texts' ) ? Reserve::invoice_texts( ih_held( ih_stay( array( 'id' => 16 ) ), array() ) ) : array( 'missing' ) ) );

/* ------------------------------------------------------------------ */
echo "2. Paid, On hold, a mix, quarantine\n";

// Paid: the invoice is no longer open (the lookup leaves it out); its order reserves the fish as today.
$paid = ih_held( ih_stay( array( 'id' => 21, 'reserved' => 1, 'reserved_orders' => array( '34221' ) ) ), array() );
check_same( 'paid: RESERVED "all 1 reserved (#34221)" (unchanged)', array( 'reserved', 'all 1 reserved (#34221)' ), array( Reserve::state( $paid )['key'], Reserve::stage_text( $paid, $now ) ) );
// On hold (cheque): the order already holds the fish; the invoice is still "published" (not paid). Counted once.
$counts = array(
	22 => array(
		'qty'     => 1,
		'orders'  => array( '34222' ),
		'holds'   => array(),
		'invoice' => 1, // Reserve_Shop::with_invoices(): held by an unpaid order of an invoice.
	),
);
$oh_counts = method_exists( Reserve::class, 'with_invoice_holds' ) ? Reserve::with_invoice_holds( $counts, array( ih_inv( 22, 507, 1, 'Otto Samplefin' ) ) ) : array();
$oh        = Reserve::with_counts( array( ih_stay( array( 'id' => 22 ) ) ), $oh_counts )[0];
check_same( 'an order On hold for the invoice: RESERVED by that order, the invoice not counted again (0 on invoice, no tag)', array( 'reserved', 0, 1, array() ), array( Reserve::state( $oh )['key'], (int) ( $oh['on_invoice'] ?? -1 ), Reserve::state( $oh )['reserved'], method_exists( Reserve::class, 'invoice_texts' ) ? Reserve::invoice_texts( $oh ) : array( 'missing' ) ) );
// A mix: 1 reserved by a paid order, 1 on an unpaid invoice, nothing free.
$mix = ih_held( ih_stay( array( 'id' => 23, 'qty_live' => 2, 'reserved' => 1, 'reserved_orders' => array( '34230' ) ) ), array( ih_inv( 23, 508, 1, 'Maria Testwell' ) ) );
check_same( 'one fish paid, one on an unpaid invoice: RESERVED (none to sell), 1 reserved, 1 held', array( 'reserved', 1, 0 ), ih_state( $mix ) );
check( '… with the second ON INVOICE (UNPAID) badge', false !== strpos( Admin::badge_html( $mix ), 'fh-cr-badge--second' ) );
check_same( '… its words say the paid one: "1 of 2 reserved (#34230)"', '1 of 2 reserved (#34230)', Reserve::stage_text( $mix, $now ) );
// Still in quarantine: IN QT stays (the treatment is the work), the second badge says it is on an invoice.
$qt = ih_held( ih_stay( array( 'id' => 24, 'status' => 'in_qt', 'state_label' => 'in QT' ) ), array( ih_inv( 24, 509, 1, 'Otto Samplefin' ) ) );
check( 'in quarantine on an unpaid invoice: IN QT, with the second ON INVOICE (UNPAID) badge', 'in_qt' === ih_badge( Admin::badge_html( $qt ) )[0] && false !== strpos( Admin::badge_html( $qt ), 'fh-cr-badge--second' ) );
check_same( 'a closed group holds nothing, whatever an invoice says', array( 'closed', 0 ), array( Reserve::state( ih_held( ih_stay( array( 'id' => 25, 'status' => 'closed', 'qty_live' => 0 ) ), array( ih_inv( 25, 510, 1, 'X' ) ) ) )['key'], Reserve::state( ih_held( ih_stay( array( 'id' => 25, 'status' => 'closed', 'qty_live' => 0 ) ), array( ih_inv( 25, 510, 1, 'X' ) ) ) )['invoiced'] ?? -1 ) );

/* ------------------------------------------------------------------ */
echo "3. The Board: lines, counters; the phone; the product box counts\n";

$plain = ih_stay( array( 'id' => 31, 'qty_live' => 2, 'qty_arrived' => 2 ) );
check_same( 'Board_Lines::state_key() reads the same rule', array( 'invoiced', 'invoiced', 'ready' ), array( Board_Lines::state_key( $cf ), Board_Lines::state_key( $gb ), Board_Lines::state_key( $cw ) ) );
$card = Board_Lines::card( array( $gb, ih_stay( array( 'id' => 32, 'species' => 'Invented Goby', 'qty_live' => 2 ) ) ) );
check_same( 'the same fish and size, one group on an invoice, one not: two lines (ON INVOICE × 1, CLEARED × 2)', array( array( 'invoiced', 1 ), array( 'cleared', 2 ) ), array_map( static function ( $l ) { return array( $l['state'], $l['qty'] ); }, $card['lines'] ) );
$bs = Board_Lines::badge_stay( array( 'stays' => array( $cw ) ) );
check_same( 'a line\'s badge carries its fish on invoices', 1, (int) ( $bs['on_invoice'] ?? -1 ) );
$sum = Reserve::stage_sum( array( $two, $cf ) );
check_same( 'a line of several groups sums its fish on invoices, each group capped at its fish alive, and merges their invoices', array( 4, 4, 3 ), array( $sum['qty_live'], (int) ( $sum['on_invoice'] ?? -1 ), count( (array) ( $sum['on_invoices'] ?? array() ) ) ) );

$totals = Admin::totals( array( array( 'status' => 'active', 'occupants' => array( $cf, $gb, $cw, $paid, $mix, $qt, $plain ) ) ) );
check_same( 'the counters: ON INVOICE groups have their own counter and are never "for sale" or "cleared"; a group partly invoiced stays where it is', array( 2, 1, 1, 2, 1 ), array( (int) ( $totals['on_invoice'] ?? -1 ), $totals['ready'], $totals['cleared'], $totals['reserved'], $totals['in_qt'] ) );

$o = Front_Desk::occupant( $cf );
check_same( 'the phone: badge invoiced, label "on invoice (unpaid)", nothing ready, the tag\'s words', array( 'invoiced', 'on invoice (unpaid)', 0, "1 held for Maria Testwell's invoice (12/1/26), not paid yet" ), array( $o['badge'], $o['stateLabel'], $o['ready'], $o['invoiceText'] ?? null ) );
$o = Front_Desk::occupant( $cw );
check_same( '… the cleaner wrasse: READY, 1 ready, the tag', array( 'ready', 1, "1 held for Maria Testwell's invoice (12/1/26), not paid yet" ), array( $o['badge'], $o['ready'], $o['invoiceText'] ?? null ) );

// The phone is drawn outside wp-admin, where the Admin class is not loaded: it must never be asked for (a fatal error on the phone).
check( 'the phone\'s code never calls the Admin class (not loaded outside wp-admin)', false === strpos( (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/class-front-desk.php' ), 'Admin::' ) );

$box = Admin::product_box_counts( array( $cw ) );
check_same( 'the product box\'s count: 1 for sale, 1 on an unpaid invoice (not 2 for sale)', array( 1, 0, 1 ), array( $box['for_sale'], $box['reserved'], (int) ( $box['on_invoice'] ?? -1 ) ) );

/* ------------------------------------------------------------------ */
echo "4. The stock warning: only a real mismatch, in plain words\n";

$row = static function ( $stock, $product = 7 ) {
	return array(
		'product_id' => $product,
		'size_slug'  => '',
		'label'      => 'Invented Fish',
		'stock'      => $stock,
	);
};
$with = static function ( array $stays, array $rows, array $counts = array() ) {
	return method_exists( Reserve::class, 'with_invoice_holds' ) ? Reserve::with_invoice_holds( $counts, $rows ) : $counts;
};
// The coralfish: shop 0, 1 alive for sale, on the invoice → nothing to say.
$s = array( ih_stay( array( 'id' => 41, 'product_id' => 7, 'sale_ready' => true ) ) );
check_same( 'shop 0, 1 fish on an unpaid invoice: no warning (was "Shop says 0 in stock, tanks have 1 ready")', array(), Reserve::stock_warnings( array( $row( 0 ) ), $s, $with( $s, array( ih_inv( 41, 601, 1, 'Maria Testwell' ) ) ) ) );
// The goby: shop 0, not for sale yet, on the invoice.
$s = array( ih_stay( array( 'id' => 42, 'product_id' => 7 ) ) );
check_same( 'shop 0, 1 fish not for sale yet on an unpaid invoice: no warning (was "… 0 ready (+1 not for sale yet)")', array(), Reserve::stock_warnings( array( $row( 0 ) ), $s, $with( $s, array( ih_inv( 42, 602, 1, 'Otto Samplefin' ) ) ) ) );
// The cleaner wrasse: shop 1, 2 alive, 1 on the invoice.
$s = array( ih_stay( array( 'id' => 43, 'product_id' => 7, 'sale_ready' => true, 'qty_live' => 2 ) ) );
check_same( 'shop 1, 2 alive with 1 on an unpaid invoice: no warning', array(), Reserve::stock_warnings( array( $row( 1 ) ), $s, $with( $s, array( ih_inv( 43, 603, 1, 'Maria Testwell' ) ) ) ) );
// A real mismatch: the shop sells more than the tanks hold.
$s    = array( ih_stay( array( 'id' => 44, 'product_id' => 7, 'sale_ready' => true ) ) );
$warn = Reserve::stock_warnings( array( $row( 2 ) ), $s, array() );
check_same( 'shop 2, tanks 1: it warns, saying what it means and what to do', 'The shop has 1 more for sale than the tanks can cover (shop stock 2; fish in the tanks that are neither reserved nor on an invoice: 1). Lower the stock on the product to match, or check that every fish of this kind is logged in its tank under this product.', $warn[0]['text'] ?? '' );
// The juvenile of another kind logged as this fish until it is identified: shop 3, tanks 4.
$s    = array( ih_stay( array( 'id' => 45, 'product_id' => 7, 'sale_ready' => true, 'qty_live' => 3 ) ), ih_stay( array( 'id' => 46, 'product_id' => 7, 'sale_ready' => true, 'needs_id' => 1 ) ) );
$warn = Reserve::stock_warnings( array( $row( 3 ) ), $s, array() );
check_same( 'shop 3, tanks 4 with a fish still to be identified: it still warns, plainly, and says why it may be', 'The tanks have 1 more than the shop has for sale (shop stock 3; fish in the tanks that are neither reserved nor on an invoice: 4). 1 of them still needs identifying and may be a different fish — identify it (Fish groups tab or the phone), or set the stock on the product to match.', $warn[0]['text'] ?? '' );
$s    = array( ih_stay( array( 'id' => 47, 'product_id' => 7, 'qty_live' => 2 ) ) );
$warn = Reserve::stock_warnings( array( $row( 0 ) ), $s, array() );
check_same( 'shop 0, 2 not for sale yet and on no invoice: a warning that says so, and what to do', 'The tanks have 2 more than the shop has for sale (shop stock 0; fish in the tanks that are neither reserved nor on an invoice: 2, none of them ready yet). If these fish are for sale, raise the stock on the product to match; if some died or left, log that on the Board or the phone.', $warn[0]['text'] ?? '' );
check_same( 'the rows that warn still carry their numbers (free counts the fish not on an invoice)', array( 2, 0, 2 ), array( $warn[0]['free'] ?? null, $warn[0]['ready'] ?? null, $warn[0]['later'] ?? null ) );

/* ------------------------------------------------------------------ */
echo "5. Through the room: the lookup, trashed / withdrawn / draft, nothing stored, nothing written to the shop\n";

class FST_Shipment {
	public static function get_by_order( $order_id ) {
		return array();
	}
}
$GLOBALS['fh_now'] = '2026-12-02 09:00:00';
$today             = (string) current_time( 'Y-m-d' );
$settings          = Settings::get();
$protocols         = Settings::protocols();
add_filter( 'fishotel_cleanroom_batch_present', 'ih_true' );
function ih_true() {
	return true;
}
// The Invoices lookup, as the site's database would answer it: published, not paid, product in the shop.
$GLOBALS['ih_open'] = array();
add_filter( 'fishotel_cleanroom_invoice_holds', 'ih_lookup', 10, 2 );
function ih_lookup( $rows, $stay_ids ) {
	$out = array();
	foreach ( $GLOBALS['ih_open'] as $r ) {
		if ( in_array( (int) $r['stay_id'], array_map( 'intval', (array) $stay_ids ), true ) ) {
			$out[] = $r;
		}
	}
	return $out;
}
function ih_fresh() {
	Reserve_Shop::reset();
	Reserve_Shop::flush();
	Ship_Lines::flush();
}
function ih_place( Fake_Store $store, $tank_number, $species, $qty, $product, $sale ) {
	global $today, $settings;
	$tank = $store->tank_by_number( $tank_number );
	$date = Replay::add_days( $today, -40 );
	$id   = $store->create_stay( array( 'species' => $species, 'checkin_date' => $date, 'tank_id' => (int) $tank['id'], 'product_id' => $product, 'size_slug' => 'small', 'size_label' => 'Small' ) );
	$store->record_event( $id, array( 'type' => 'arrival', 'qty' => $qty, 'to_tank_id' => (int) $tank['id'], 'event_at' => Front_Desk::event_at_for_date( $date, $today ) ), $today, $settings );
	$store->record_event( $id, array( 'type' => 'clear', 'note' => Replay::NOTE_CLEARED . Replay::add_days( $today, -20 ), 'event_at' => Front_Desk::event_at_for_date( Replay::add_days( $today, -20 ), $today ) ), $today, $settings );
	$store->record_event( $id, array( 'type' => 'note', 'note' => Replay::NOTE_SALE_READY . $sale, 'event_at' => gmdate( 'Y-m-d H:i:s' ) ), $today, $settings );
	return $id;
}
function ih_room( Fake_Store $store ) {
	global $today, $settings, $protocols;
	ih_fresh();
	$out = array();
	foreach ( $store->room( $today, $settings, $protocols )['tanks'] as $tank ) {
		foreach ( $tank['occupants'] as $stay ) {
			$out[ (int) $stay['id'] ] = $stay;
		}
	}
	return $out;
}

$store = new Fake_Store();
$past  = Replay::add_days( $today, -15 );
$later = Replay::add_days( $today, 7 );
$ids   = array(
	'cf' => ih_place( $store, 121, 'Invented Coralfish', 1, 951, $past ),
	'cw' => ih_place( $store, 121, 'Invented Cleaner Wrasse', 2, 952, $past ),
	'gb' => ih_place( $store, 121, 'Invented Goby', 1, 953, $later ),
	'tr' => ih_place( $store, 121, 'Invented Anthias', 1, 954, $past ),
);
foreach ( array( 951, 952, 953, 954 ) as $p ) {
	new Fh_Shop_Product( $p, 'Invented ' . $p, array( 'quarantined-fish' ) );
}
$GLOBALS['ih_open'] = array(
	ih_inv( $ids['cf'], 701, 1, 'Maria Testwell' ),
	ih_inv( $ids['cw'], 702, 1, 'Otto Samplefin' ),
	ih_inv( $ids['gb'], 703, 1, 'Maria Testwell' ),
	ih_inv( $ids['tr'], 704, 1, 'Otto Samplefin' ),
);
$occ = ih_room( $store );
check_same( 'the Board\'s room carries the invoice holds: coralfish, cleaner wrasse, goby, anthias', array( 1, 1, 1, 1 ), array( (int) ( $occ[ $ids['cf'] ]['on_invoice'] ?? -1 ), (int) ( $occ[ $ids['cw'] ]['on_invoice'] ?? -1 ), (int) ( $occ[ $ids['gb'] ]['on_invoice'] ?? -1 ), (int) ( $occ[ $ids['tr'] ]['on_invoice'] ?? -1 ) ) );
check_same( '… and their badges: ON INVOICE, READY (1 of 2 still for sale), ON INVOICE, ON INVOICE', array( 'invoiced', 'ready', 'invoiced', 'invoiced' ), array( Reserve::state( $occ[ $ids['cf'] ] )['key'], Reserve::state( $occ[ $ids['cw'] ] )['key'], Reserve::state( $occ[ $ids['gb'] ] )['key'], Reserve::state( $occ[ $ids['tr'] ] )['key'] ) );
$rows = array();
foreach ( Admin::stays_tab_rows( $store, Admin::filters_from_request( array() ), $today, $settings ) as $s ) {
	$rows[ (int) $s['id'] ] = $s;
}
check_same( 'the Stays tab reads the same holds', array( 'invoiced', 'ready' ), array( Reserve::state( $rows[ $ids['cf'] ] )['key'], Reserve::state( $rows[ $ids['cw'] ] )['key'] ) );
$sale = array_map( 'intval', array_column( Admin::stays_tab_rows( $store, Admin::filters_from_request( array( 'ready' => '1' ) ), $today, $settings ), 'id' ) );
check_same( '"For sale now": the cleaner wrasse (1 left to sell) yes, the coralfish (on an invoice) no', array( true, false ), array( in_array( $ids['cw'], $sale, true ), in_array( $ids['cf'], $sale, true ) ) );
$pbox = Admin::product_stays( $store, 951, $today, $settings );
check_same( 'the product screen\'s box reads the same holds', array( 1, 'invoiced' ), array( (int) ( $pbox[0]['on_invoice'] ?? -1 ), Reserve::state( $pbox[0] )['key'] ) );
$screen = Front_Desk::screen_from( $store, 121, $settings, $today );
$phone  = array();
foreach ( $screen['tank']['occupants'] as $o ) {
	$phone[ (int) $o['stayId'] ] = $o['badge'];
}
check_same( 'the phone\'s tank screen reads them too', array( 'invoiced', 'ready' ), array( $phone[ $ids['cf'] ] ?? '', $phone[ $ids['cw'] ] ?? '' ) );

// Nothing is stored for a hold: the cached reservations carry none, so there is nothing to clean up.
$cached = get_transient( Reserve_Shop::TRANSIENT );
check( 'the stored reservations hold no invoice fish (a hold is read each time, never written)', is_array( $cached ) && ! preg_match( '/on_invoice/', (string) wp_json_encode( $cached ) ) );
// The anthias' invoice goes to the Trash; the goby's draft is withdrawn: the lookup stops naming them.
$GLOBALS['ih_open'] = array( ih_inv( $ids['cf'], 701, 1, 'Maria Testwell' ), ih_inv( $ids['cw'], 702, 1, 'Otto Samplefin' ) );
$occ = ih_room( $store );
check_same( 'trashed / withdrawn / still a draft (the lookup leaves them out): READY / CLEARED again at once, no cleanup', array( 'ready', 0, 'cleared', 0 ), array( Reserve::state( $occ[ $ids['tr'] ] )['key'], (int) ( $occ[ $ids['tr'] ]['on_invoice'] ?? -1 ), Reserve::state( $occ[ $ids['gb'] ] )['key'], (int) ( $occ[ $ids['gb'] ]['on_invoice'] ?? -1 ) ) );
// Reserving switched off: nothing held (as 0.46.27), the lookup is not asked.
$GLOBALS['ih_asked'] = 0;
add_filter(
	'fishotel_cleanroom_invoice_holds',
	static function ( $rows ) {
		$GLOBALS['ih_asked']++;
		return $rows;
	},
	20
);
$off = Admin::stays_tab_rows( $store, Admin::filters_from_request( array() ), $today, array_merge( $settings, array( Reserve::SETTING => false ) ) );
check_same( 'reserving switched off: no invoice holds, the lookup not asked', array( 0, 0 ), array( array_sum( array_map( static function ( $s ) { return (int) ( $s['on_invoice'] ?? 0 ); }, $off ) ), $GLOBALS['ih_asked'] ) );

// Shop stock: nothing in the Clean Room's reserve code writes it.
$code = '';
foreach ( array( 'class-reserve.php', 'class-reserve-shop.php', 'class-admin.php', 'class-board-lines.php', 'class-front-desk.php', 'class-store.php' ) as $f ) {
	$code .= (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/' . $f );
}
check( 'shop stock is never written: no stock setter in the code the holds run through', ! preg_match( '/set_stock_quantity|wc_update_product_stock|update_post_meta\(\s*[^,]+,\s*[\'"]_stock[\'"]/', $code ) );

/* ------------------------------------------------------------------ */
echo "6. As the screens render\n";

$occ        = ih_room( $store );
$room       = $store->room( $today, $settings, $protocols );
$tanks      = $room['tanks'];
$todo       = $room['todo'];
$filters    = Admin::filters_from_request( array() );
$labels_url = 'https://example.test/labels';
$groups     = \FisHotel\Misc\Sections\Clean_Room\Layout::group( $store->buildings(), $tanks );
$totals     = Admin::totals( $tanks );
$doses      = \FisHotel\Misc\Sections\Clean_Room\Dose::board_doses( $store->latest_doses() );
$sizes      = \FisHotel\Misc\Sections\Clean_Room\Sizes::standard( $store, $settings )['sizes'];
$temp       = \FisHotel\Misc\Sections\Clean_Room\Admin_Temp::board( $store, $tanks, $protocols, $today );
$origins    = Admin::origins( $store, $tanks );
$tab        = 'board';
$tables_ok  = true;
ob_start();
include FISHOTEL_MISC_PATH . 'includes/sections/clean-room/views/board.php';
$board = (string) ob_get_clean();
check( 'the Board\'s counters show "on invoice (unpaid)"', 1 === preg_match( '/<strong>1<\/strong> group on invoice \(unpaid\)</', $board ) );
check( 'the Board\'s legend shows the ON INVOICE (UNPAID) badge with its meaning', 1 === preg_match( '/<li><span class="fh-cr-badge fh-cr-badge--invoiced">on invoice \(unpaid\)<\/span> Every fish is on an invoice the customer has not paid yet\./', $board ) );
check( 'the coralfish\'s line: ON INVOICE (UNPAID) badge, a tinted row, the linked tag', 1 === preg_match( '/<li class="[^"]*is-invoiced[^"]*">\s*<button type="button" class="fh-cr-cardline__name"[^>]*>Invented Coralfish<\/button>.*?fh-cr-badge--invoiced">on invoice \(unpaid\)<.*?<a class="fh-cr-oninvoice" href="[^"]*id=701">1 held for Maria Testwell&#039;s invoice/s', $board ) );
check( 'the cleaner wrasse\'s line: READY with the second badge and its tag, not tinted', 1 === preg_match( '/<li class="([^"]*)">\s*<button type="button" class="fh-cr-cardline__name"[^>]*>Invented Cleaner Wrasse<\/button>.*?fh-cr-badge--ready">.*?fh-cr-badge--second">on invoice \(unpaid\)<.*?id=702">1 held for Otto Samplefin&#039;s invoice/s', $board, $m ) && false === strpos( $m[1], 'is-invoiced' ) );
check( '… its second badge sits under the row, not in the badge column (the card\'s columns keep their width: no "Hold ..." names)', 1 === preg_match( '/>Invented Cleaner Wrasse<\/button>.*?<span class="fh-cr-cardline__state">(.*?)<\/span>\s*<span class="fh-cr-cardline__notes">/s', $board, $m ) && false === strpos( $m[1], 'fh-cr-badge--second' ) );
$admin_css = (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/css/clean-room-admin.css' );
check( 'the stylesheet: the badge, the tinted row, the tag (dark Board) and the tag on the light product screen', 1 === preg_match( '/\.fh-cr-badge--invoiced\s*\{/', $admin_css ) && 1 === preg_match( '/\.fh-cr-cardline\.is-invoiced\s*\{/', $admin_css ) && 1 === preg_match( '/\.fh-cr-oninvoice\s*\{/', $admin_css ) && 1 === preg_match( '/\.fh-cr-metabox \.fh-cr-oninvoice\s*\{/', $admin_css ) );

check( '… and in a tank card\'s badge column ON INVOICE (UNPAID) takes two rows, so the column stays narrow', 1 === preg_match( '/\.fh-cr-cardline__state \.fh-cr-badge--invoiced\s*\{[^}]*max-width:[^}]*white-space:\s*normal/', $admin_css ) );

// The Stays tab.
$tab            = 'stays';
$can_settings   = false;
$stays          = Admin::stays_tab_rows( $store, $filters, $today, $settings );
$show_closed    = false;
$closed_stays   = array();
$csv_url        = 'https://example.test/csv';
$xlsx_url       = 'https://example.test/xlsx';
$flash          = '';
$fish_tanks     = Admin::existing_tanks( $store->tanks( false ) );
$picks          = array( 'suppliers' => array(), 'origins' => array() );
$product_states = array();
$stock_notes    = array();
ob_start();
include FISHOTEL_MISC_PATH . 'includes/sections/clean-room/views/stays.php';
$stays_html = (string) ob_get_clean();
$cell       = static function ( $id ) use ( $stays_html ) {
	$from = strpos( $stays_html, 'id="fh-cr-stay-' . (int) $id . '"' );
	$row  = false === $from ? '' : substr( $stays_html, $from, strpos( $stays_html, '</tr>', $from ) - $from );
	return preg_match( '/<td[^>]*>\s*<span[^>]*class="fh-cr-badge[^"]*".*?<\/td>/s', $row, $m ) ? $m[0] : '';
};
check( 'the Stays tab\'s State column: the coralfish ON INVOICE (UNPAID) with the linked tag', false !== strpos( $cell( $ids['cf'] ), 'fh-cr-badge--invoiced">on invoice (unpaid)<' ) && 1 === preg_match( '/<a class="fh-cr-oninvoice fh-cr-sub" href="[^"]*id=701">1 held for Maria Testwell&#039;s invoice/', $cell( $ids['cf'] ) ) );
check( '… the cleaner wrasse READY, the second badge, "1 ready" and the tag', false !== strpos( $cell( $ids['cw'] ), 'fh-cr-badge--ready' ) && false !== strpos( $cell( $ids['cw'] ), 'fh-cr-badge--second' ) && false !== strpos( $cell( $ids['cw'] ), '1 ready' ) && false !== strpos( $cell( $ids['cw'] ), 'id=702' ) );

// The product screen's box.
$meta_box = static function ( $product_id, array $notes ) use ( $store, $today, $settings ) {
	$stays        = Admin::product_stays( $store, $product_id, $today, $settings );
	$facts        = $store->product_facts( $product_id, $today, $settings );
	$board_url    = 'https://example.test/stays';
	$stock_notes  = $notes;
	$release_ts   = 0;
	$release_url  = '';
	$nonce_action = 'fh-test-' . $product_id;
	$fish_page    = '';
	ob_start();
	include FISHOTEL_MISC_PATH . 'includes/sections/clean-room/views/meta-box.php';
	return (string) ob_get_clean();
};
$html = $meta_box( 951, array() );
check( 'the box (coralfish): "0 fish ready · 1 on an unpaid invoice", the badge and the linked tag; no "For sale now"', 1 === preg_match( '/0 fish ready\s*·\s*1 fish on an unpaid invoice/', $html ) && false !== strpos( $html, 'fh-cr-badge--invoiced">on invoice (unpaid)<' ) && false !== strpos( $html, 'class="fh-cr-oninvoice"' ) && false === strpos( $html, 'For sale now' ) );
check( '… and it says why nothing is for sale, plainly', false !== strpos( $html, 'None left to sell now: every fish that is ready is reserved for an order or held for an invoice that is not paid yet.' ) );
$html = $meta_box( 952, array() );
check( 'the box (cleaner wrasse): "1 fish ready · 1 on an unpaid invoice"', 1 === preg_match( '/1 fish ready\s*·\s*1 fish on an unpaid invoice/', $html ) );
$note = Reserve::stock_warnings( array( $row( 2, 951 ) ), array( $pbox[0] ), method_exists( Reserve_Shop::class, 'counts_with_holds' ) ? Reserve_Shop::counts_with_holds( $store, $settings, array( $ids['cf'] ) ) : array() );
$html = $meta_box( 951, $note );
check( 'a real mismatch shows as a warning the box marks as one, with what to do', 1 === preg_match( '/<p class="fh-cr-metabox__warn">.*?The shop has 2 more for sale than the tanks can cover.*?Lower the stock on the product to match/s', $html ) );

fh_finish();
