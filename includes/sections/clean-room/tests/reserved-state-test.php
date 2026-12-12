<?php
/**
 * One rule for RESERVED (Reserve::state()): a group every fish of which is
 * reserved — by a paid order, by hand, or both — wears RESERVED on every
 * screen (the Board's tank cards, the Stays tab's State column, the Front
 * Desk / Shop App phone and the Board's counters), whether its sale date
 * has come or not; a group only partly reserved keeps its own badge and
 * says the split ("1 of 2 reserved (#…)"). A group still in quarantine
 * keeps IN QT (its treatment is what the room works on) and says "all 1
 * reserved". The reservation itself is not touched: an order Processing or
 * On hold holds its fish, Pending payment does not hold its own (a Batch
 * combined-box order listing it does), Completed / Shipped take them out,
 * Cancelled / Refunded release them. Then what the review found: a line of
 * several groups caps each at its fish alive, the rule's guards (closed,
 * nothing alive), the line's badge, the Board's purple row, the Stays tab's
 * "For sale now" and the product screen's box.
 *
 * Invented fish, customers and order numbers. No WordPress, no WooCommerce,
 * no database: the in-memory store and the stand-in shop.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/reserved-state-test.php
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

// The template helpers the views echo with (wp-stubs.php has the returning ones).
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
/** selected() / checked() / disabled(): the attribute when the two values are the same. */
function rs_form_attribute( $name, $a, $b, $echo ) {
	$out = (string) $a === (string) $b ? ' ' . $name . '="' . $name . '"' : '';
	if ( $echo ) {
		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed attribute.
	}
	return $out;
}
if ( ! function_exists( 'selected' ) ) {
	function selected( $a, $b = true, $echo = true ) {
		return rs_form_attribute( 'selected', $a, $b, $echo );
	}
}
if ( ! function_exists( 'checked' ) ) {
	function checked( $a, $b = true, $echo = true ) {
		return rs_form_attribute( 'checked', $a, $b, $echo );
	}
}
if ( ! function_exists( 'disabled' ) ) {
	function disabled( $a, $b = true, $echo = true ) {
		return rs_form_attribute( 'disabled', $a, $b, $echo );
	}
}
if ( ! function_exists( 'wp_nonce_field' ) ) {
	function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $echo = true ) {
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( wp_create_nonce( $action ) ) . '">';
	}
}

$now = 1800000000;

/** A cleared group in clean water, as the Board hydrates it. */
function rs_stay( array $more = array() ) {
	// Where it stands, unless the test says: a group finished with quarantine is in a Clean Room tank, one in QT in
	// a Spa tank ('area' => '' = a tank the screen does not know). "Ready" asks for the Clean Room (Reserve::sellable()).
	if ( ! array_key_exists( 'area', $more ) && ! array_key_exists( 'stand_area', $more ) ) {
		$more['area'] = 'in_qt' === ( $more['status'] ?? 'cleared' ) ? 'spa' : 'clean';
	}
	return array_merge(
		array(
			'id'              => 1,
			'species'         => 'Invented Clown Tang',
			'product_id'      => 0,
			'qty_arrived'     => 2,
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

/** Reserve::state(), or nothing where it is not there yet (so the test fails, never dies). */
function rs_state( array $stay ) {
	return method_exists( Reserve::class, 'state' ) ? Reserve::state( $stay ) : array( 'key' => null, 'all' => null, 'part' => null, 'reserved' => null, 'free' => null );
}

/** The words of a badge (its CSS key and its text). */
function rs_badge( $html ) {
	return preg_match( '/class="fh-cr-badge fh-cr-badge--([a-z_]+)">([^<]*)</', (string) $html, $m ) ? array( $m[1], $m[2] ) : array( '', '' );
}

/* ------------------------------------------------------------------ */
echo "1. The rule: every fish reserved = RESERVED, before and after the sale date\n";

$by_hand = array( array( 'who' => 'Order', 'qty' => 1, 'at' => $now ) );

// Like the Clown Tang on #35039: a group of 1, paid order still Processing, its sale date not come yet.
$ct = rs_stay( array( 'reserved' => 1, 'reserved_orders' => array( '35039' ) ) );
check_same( 'a group of 1 reserved by a paid order, not for sale yet: RESERVED (was CLEARED)', array( 'reserved', 'reserved' ), rs_badge( Admin::badge_html( $ct ) ) );
check_same( '… its words: "all 1 reserved (#35039)"', 'all 1 reserved (#35039)', Reserve::stage_text( $ct, $now ) );
check_same( '… the same once its sale date has come', array( 'reserved', 'reserved' ), rs_badge( Admin::badge_html( array_merge( $ct, array( 'sale_ready' => true ) ) ) ) );
check_same( '… still "all 1 reserved (#35039)" then', 'all 1 reserved (#35039)', Reserve::stage_text( array_merge( $ct, array( 'sale_ready' => true ) ), $now ) );

// Like the foxface: reserved by hand (only possible once it is for sale).
$fx = rs_stay( array( 'species' => 'Invented Foxface', 'sale_ready' => true, 'reserved' => 1, 'reserved_holds' => $by_hand ) );
check_same( 'reserved by hand, for sale: RESERVED (as before)', array( 'reserved', 'reserved' ), rs_badge( Admin::badge_html( $fx ) ) );
check_same( '… "all 1 reserved (Order — by hand, today)" (as before)', 'all 1 reserved (Order — by hand, today)', Reserve::stage_text( $fx, $now + 60 ) );

// A mix: one fish for a paid order, one by hand.
$mix = rs_stay( array( 'species' => 'Invented Wrasse', 'sale_ready' => true, 'qty_live' => 2, 'reserved' => 2, 'reserved_orders' => array( '35041' ), 'reserved_holds' => array( array( 'who' => 'Mike S.', 'qty' => 1, 'at' => $now ) ) ) );
check_same( 'a mix of a paid order and a hold by hand covering every fish: RESERVED', array( 'reserved', 'reserved' ), rs_badge( Admin::badge_html( $mix ) ) );
check_same( '… a mix on a group not for sale yet: RESERVED too', array( 'reserved', 'reserved' ), rs_badge( Admin::badge_html( array_merge( $mix, array( 'sale_ready' => false ) ) ) ) );

// More held than alive (a fish died after it was sold): every fish alive is reserved.
check_same( 'more reserved than alive (a loss after the sale): RESERVED, counted as the fish alive', array( 'reserved', true, 1 ), array( rs_state( array_merge( $ct, array( 'reserved' => 3 ) ) )['key'], rs_state( array_merge( $ct, array( 'reserved' => 3 ) ) )['all'], rs_state( array_merge( $ct, array( 'reserved' => 3 ) ) )['reserved'] ) );

/* ------------------------------------------------------------------ */
echo "2. Partly reserved: its own badge, and the split said\n";

// Like the Redspotted Sandperch on #35041: 1 of 2 sold, not for sale yet.
$sp = rs_stay( array( 'species' => 'Invented Sandperch', 'qty_live' => 2, 'reserved' => 1, 'reserved_orders' => array( '35041' ) ) );
check_same( '1 of 2 reserved, not for sale yet: FINISHED QT', array( 'cleared', 'finished QT' ), rs_badge( Admin::badge_html( $sp ) ) );
check_same( '… the split said: "1 of 2 reserved (#35041)"', '1 of 2 reserved (#35041)', Reserve::stage_text( $sp, $now ) );
check_same( '… Reserve::state(): cleared, partly, 1 reserved, 1 free', array( 'cleared', false, true, 1, 1 ), array( rs_state( $sp )['key'], rs_state( $sp )['all'], rs_state( $sp )['part'], rs_state( $sp )['reserved'], rs_state( $sp )['free'] ) );
$ff = rs_stay( array( 'species' => 'Invented Firefish', 'sale_ready' => true, 'qty_live' => 3, 'reserved' => 1, 'reserved_orders' => array( '35034' ) ) );
check_same( '1 of 3 reserved, for sale: READY and "2 ready · 1 reserved (#35034)" (as before)', array( 'ready', '2 ready · 1 reserved (#35034)' ), array( rs_badge( Admin::badge_html( $ff ) )[0], Reserve::stage_text( $ff, $now ) ) );
check_same( 'nothing reserved: its badge, no words', array( 'cleared', '' ), array( rs_badge( Admin::badge_html( rs_stay() ) )[0], Reserve::stage_text( rs_stay(), $now ) ) );

/* ------------------------------------------------------------------ */
echo "3. In quarantine and closed\n";

$qt = rs_stay( array( 'status' => 'in_qt', 'state_label' => 'in QT', 'reserved' => 1, 'reserved_orders' => array( '35035' ) ) );
check_same( 'every fish reserved while still in quarantine: IN QT stays (the treatment is the work), the words say it is sold', array( 'in_qt', 'all 1 reserved (#35035)' ), array( rs_badge( Admin::badge_html( $qt ) )[0], Reserve::stage_text( $qt, $now ) ) );
check_same( '… Reserve::all_reserved() is still true for it (every fish alive is held)', true, Reserve::all_reserved( $qt ) );
check_same( 'a closed group is CLOSED whatever is counted', 'closed', rs_state( rs_stay( array( 'status' => 'closed', 'qty_live' => 0, 'reserved' => 1 ) ) )['key'] );

/* ------------------------------------------------------------------ */
echo "4. The Board: lines, counters\n";

$plain = rs_stay( array( 'id' => 2, 'qty_live' => 2 ) );
check_same( 'Board_Lines::state_key() is the same rule', array( 'reserved', 'cleared', 'reserved', 'ready' ), array( Board_Lines::state_key( $ct ), Board_Lines::state_key( $sp ), Board_Lines::state_key( $fx ), Board_Lines::state_key( $ff ) ) );
$card = Board_Lines::card( array( $ct, $plain ) );
check_same( 'the same fish and size, one group sold out, one not: two lines (RESERVED × 1, CLEARED × 2)', array( array( 'reserved', 1 ), array( 'cleared', 2 ) ), array_map( static function ( $l ) { return array( $l['state'], $l['qty'] ); }, $card['lines'] ) );
$ready_card = Board_Lines::card( array( array_merge( $fx, array( 'sale_ready_date' => '2026-11-17' ) ) ) );
check_same( 'a RESERVED line whose sale date has come does not say "on sale …" again', '', Board_Lines::sale_text( $ready_card['lines'][0] ) );
$later_card = Board_Lines::card( array( array_merge( $ct, array( 'sale_ready_date' => '2026-12-09' ) ) ) );
check_same( '… one not for sale yet still says when', 'ready 12-09-26', Board_Lines::sale_text( $later_card['lines'][0] ) );

$tanks  = array(
	array( 'status' => 'active', 'occupants' => array( $ct, $sp, $fx, $ff, $plain, $mix, $qt ) ),
);
$totals = Admin::totals( $tanks );
check_same( 'the counters: a sold-out group is "reserved", never "cleared" or "for sale"; a partly sold one stays where it is; QT stays QT', array( 1, 2, 1, 3 ), array( $totals['in_qt'], $totals['cleared'], $totals['ready'], $totals['reserved'] ) );

/* ------------------------------------------------------------------ */
echo "5. The phone (Front Desk / Shop App)\n";

$o = Front_Desk::occupant( $ct );
check_same( 'the Clown Tang: badge reserved, label reserved, "all 1 reserved (#35039)"', array( 'reserved', 'reserved', 'all 1 reserved (#35039)', 0 ), array( $o['badge'], $o['stateLabel'], $o['reservedText'], $o['ready'] ) );
$o = Front_Desk::occupant( $sp );
check_same( 'the Sandperch: badge FINISHED QT, "1 of 2 reserved (#35041)"', array( 'cleared', 'finished QT', '1 of 2 reserved (#35041)' ), array( $o['badge'], $o['stateLabel'], $o['reservedText'] ) );
$o = Front_Desk::occupant( $qt );
check_same( 'in quarantine: badge in_qt, "all 1 reserved (#35035)"', array( 'in_qt', 'all 1 reserved (#35035)' ), array( $o['badge'], $o['reservedText'] ) );

/* ------------------------------------------------------------------ */
echo "6. Through the shop: which orders hold fish (unchanged), and what the screens say\n";

class FST_Shipment {
	public static function get_by_order( $order_id ) {
		return $GLOBALS['fh_shipments'][ (int) $order_id ] ?? array();
	}
}
$GLOBALS['fh_shipments'] = array();
$GLOBALS['fh_now']       = '2026-12-02 09:00:00';
$today                   = (string) current_time( 'Y-m-d' );
$settings                = Settings::get();
$protocols               = Settings::protocols();
add_filter( 'fishotel_cleanroom_batch_present', 'rs_true' );
function rs_true() {
	return true;
}
function rs_fresh() {
	Reserve_Shop::reset();
	Reserve_Shop::flush();
	Ship_Lines::flush();
}
function rs_place( Fake_Store $store, $tank_number, $species, $qty, $product, $sale ) {
	global $today, $settings;
	$tank = $store->tank_by_number( $tank_number );
	$date = Replay::add_days( $today, -40 );
	$id   = $store->create_stay( array( 'species' => $species, 'checkin_date' => $date, 'tank_id' => (int) $tank['id'], 'product_id' => $product, 'size_slug' => 'small', 'size_label' => 'Small' ) );
	$store->record_event( $id, array( 'type' => 'arrival', 'qty' => $qty, 'to_tank_id' => (int) $tank['id'], 'event_at' => Front_Desk::event_at_for_date( $date, $today ) ), $today, $settings );
	$store->record_event( $id, array( 'type' => 'clear', 'note' => Replay::NOTE_CLEARED . Replay::add_days( $today, -20 ), 'event_at' => Front_Desk::event_at_for_date( Replay::add_days( $today, -20 ), $today ) ), $today, $settings );
	$store->record_event( $id, array( 'type' => 'note', 'note' => Replay::NOTE_SALE_READY . $sale, 'event_at' => gmdate( 'Y-m-d H:i:s' ) ), $today, $settings );
	return $id;
}
function rs_occupants( Fake_Store $store ) {
	global $today, $settings, $protocols;
	rs_fresh();
	$out = array();
	foreach ( $store->room( $today, $settings, $protocols )['tanks'] as $tank ) {
		foreach ( $tank['occupants'] as $stay ) {
			$out[ (int) $stay['id'] ] = $stay;
		}
	}
	return $out;
}

$store = new Fake_Store();
$later = Replay::add_days( $today, 7 );   // Not for sale yet: what invoices usually sell.
$past  = Replay::add_days( $today, -15 );  // For sale.
$cases = array(
	// key => fish, product id, fish in the group, order status, sale date.
	'processing' => array( 'Invented Clown Tang', 901, 1, 'processing', $later ),
	'on-hold'    => array( 'Invented Goby', 902, 1, 'on-hold', $later ),
	'pending'    => array( 'Invented Angel', 903, 1, 'pending', $later ),
	'ready'      => array( 'Invented Foxface', 904, 1, 'processing', $past ),
	'part'       => array( 'Invented Sandperch', 905, 2, 'processing', $later ),
	'completed'  => array( 'Invented Hawkfish', 906, 2, 'processing', $later ),
	'cancelled'  => array( 'Invented Dottyback', 907, 1, 'processing', $later ),
	'refunded'   => array( 'Invented Blenny', 908, 1, 'processing', $later ),
);
$ids    = array();
$items  = array();
$orders = array();
$n      = 35100;
foreach ( $cases as $key => $c ) {
	$parent        = new Fh_Shop_Product( $c[1], $c[0], array( 'quarantined-fish' ) );
	$variation     = new Fh_Shop_Product( $c[1] + 1000, $c[0] . ' - Small', array(), $c[1], array( 'pa_size' => 'small' ) );
	$ids[ $key ]   = rs_place( $store, 121, $c[0], $c[2], $c[1], $c[4] );
	$orders[ $key ] = fh_shop_order( new WC_Order( ++$n, $c[3], array( '_fishotel_shipping_date' => Replay::add_days( $today, 3 ) ), time() - 3600 ) );
	$items[ $key ] = $orders[ $key ]->add_item( $c[0] . ' - Small', 1, $variation, array( 'pa_size' => 'small' ) );
}
$occ = rs_occupants( $store );
$key_of = static function ( $key ) use ( &$occ, $ids ) {
	return rs_state( $occ[ $ids[ $key ] ] )['key'];
};
check_same( 'a paid order still Processing holds its fish (1 reserved) — and the group not for sale yet says RESERVED', array( 1, 'reserved' ), array( (int) $occ[ $ids['processing'] ]['reserved'], $key_of( 'processing' ) ) );
check_same( 'On hold (cheque) holds its fish too: RESERVED', array( 1, 'reserved' ), array( (int) $occ[ $ids['on-hold'] ]['reserved'], $key_of( 'on-hold' ) ) );
check_same( 'Pending payment holds nothing (unchanged): CLEARED', array( 0, 'cleared' ), array( (int) $occ[ $ids['pending'] ]['reserved'], $key_of( 'pending' ) ) );
check_same( 'a paid order on a group already for sale: RESERVED (as before)', 'reserved', $key_of( 'ready' ) );
check_same( '1 of 2 held: CLEARED, "1 of 2 reserved (#…)"', array( 'cleared', '1 of 2 reserved (#' . $orders['part']->get_order_number() . ')' ), array( $key_of( 'part' ), Reserve::stage_text( $occ[ $ids['part'] ] ) ) );

// Completed: the fish shipped come off the tank by themselves (unchanged), the rest is free.
$GLOBALS['fh_shipments'][ $orders['completed']->get_id() ][] = (object) array( 'line_item_ids' => null );
$orders['completed']->set_status( 'completed' );
rs_fresh();
Reserve_Shop::process( $store, $settings, $orders['completed']->get_id(), true );
// Cancelled and Refunded before they left: released (unchanged), nothing written.
$orders['cancelled']->set_status( 'cancelled' );
rs_fresh();
Reserve_Shop::process( $store, $settings, $orders['cancelled']->get_id(), true );
$orders['refunded']->set_status( 'refunded' );
rs_fresh();
Reserve_Shop::process( $store, $settings, $orders['refunded']->get_id(), true );
$occ = rs_occupants( $store );
check_same( 'Completed: the shipped fish taken out (2 → 1 alive), nothing reserved, CLEARED', array( 1, 0, 'cleared' ), array( (int) $occ[ $ids['completed'] ]['qty_live'], (int) $occ[ $ids['completed'] ]['reserved'], $key_of( 'completed' ) ) );
check_same( 'Cancelled: released, still 1 alive, CLEARED', array( 1, 0, 'cleared' ), array( (int) $occ[ $ids['cancelled'] ]['qty_live'], (int) $occ[ $ids['cancelled'] ]['reserved'], $key_of( 'cancelled' ) ) );
check_same( 'Refunded: released, still 1 alive, CLEARED', array( 1, 0, 'cleared' ), array( (int) $occ[ $ids['refunded'] ]['qty_live'], (int) $occ[ $ids['refunded'] ]['reserved'], $key_of( 'refunded' ) ) );

// The Board as it renders.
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
check_same( 'the Board\'s counters: 3 reserved (Processing, On hold, the one for sale), 5 cleared (Pending, the part, Completed, Cancelled, Refunded), none "for sale"', array( 3, 5, 0 ), array( $totals['reserved'], $totals['cleared'], $totals['ready'] ) );
check( '… the "reserved" counter is on the Board', 1 === preg_match( '/<strong>3<\/strong> groups reserved</', $board ) );
check( 'the Clown Tang\'s line on its tank card: RESERVED', 1 === preg_match( '/Invented Clown Tang<\/button>.*?fh-cr-badge--reserved">reserved</s', $board ) );
check( '… the Sandperch\'s: CLEARED and "1 of 2 reserved"', 1 === preg_match( '/Invented Sandperch<\/button>.*?fh-cr-badge--cleared">.*?1 of 2 reserved/s', $board ) );

// The Stays tab: its State column says the same.
$tab            = 'stays';
$can_settings   = false;
$tables_ok      = true;
$stays          = Admin::narrow_stays( $store->open_stays( $filters, $today, $settings ), $filters );
$reserved       = Reserve_Shop::ensure( $store, $settings )['counts'];
foreach ( $stays as $i => $s ) {
	$stays[ $i ]['reserved']        = (int) ( $reserved[ (int) $s['id'] ]['qty'] ?? 0 );
	$stays[ $i ]['reserved_orders'] = (array) ( $reserved[ (int) $s['id'] ]['orders'] ?? array() );
	$stays[ $i ]['reserved_holds']  = (array) ( $reserved[ (int) $s['id'] ]['holds'] ?? array() );
}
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
$row        = static function ( $id ) use ( $stays_html ) {
	$from = strpos( $stays_html, 'id="fh-cr-stay-' . (int) $id . '"' );
	return false === $from ? '' : substr( $stays_html, $from, strpos( $stays_html, '</tr>', $from ) - $from );
};
$state_cell = static function ( $id ) use ( $row ) {
	// The State column: the cell that holds the badge.
	return preg_match( '/<td[^>]*>\s*<span[^>]*class="fh-cr-badge[^"]*".*?<\/td>/s', $row( $id ), $m ) ? $m[0] : '';
};
check( 'the Stays tab\'s State column: the Clown Tang RESERVED', false !== strpos( $state_cell( $ids['processing'] ), 'fh-cr-badge--reserved">reserved<' ) );
check( '… the Sandperch CLEARED with "1 of 2 reserved" beside it', false !== strpos( $state_cell( $ids['part'] ), 'fh-cr-badge--cleared' ) && false !== strpos( $state_cell( $ids['part'] ), '1 of 2 reserved' ) );
check( '… the Angel (Pending payment) plain CLEARED', false !== strpos( $state_cell( $ids['pending'] ), 'fh-cr-badge--cleared' ) && false === strpos( $state_cell( $ids['pending'] ), 'reserved' ) );

// The phone's tank screen.
$screen = Front_Desk::screen_from( $store, 121, $settings, $today );
$phone  = array();
foreach ( $screen['tank']['occupants'] as $o ) {
	$phone[ (int) $o['stayId'] ] = array( $o['badge'], $o['reservedText'] );
}
check_same( 'the phone\'s tank 121: Clown Tang reserved, Sandperch cleared "1 of 2 reserved (#…)", Angel cleared', array( 'reserved', 'cleared', '1 of 2 reserved (#' . $orders['part']->get_order_number() . ')', 'cleared', '' ), array( $phone[ $ids['processing'] ][0], $phone[ $ids['part'] ][0], $phone[ $ids['part'] ][1], $phone[ $ids['pending'] ][0], $phone[ $ids['pending'] ][1] ) );

/* ------------------------------------------------------------------ */
echo "7. What the review found\n";

// 7.1 Two quarantine groups of the same fish and size share a line; one lost a fish after it was sold.
$j1   = rs_stay( array( 'id' => 71, 'species' => 'Invented Jawfish', 'status' => 'in_qt', 'state_label' => 'in QT', 'cleared_date' => null, 'qty_live' => 1, 'reserved' => 2, 'reserved_orders' => array( '34261' ) ) );
$j2   = rs_stay( array( 'id' => 72, 'species' => 'Invented Jawfish', 'status' => 'in_qt', 'state_label' => 'in QT', 'cleared_date' => null, 'qty_live' => 1 ) );
$jsum = Reserve::stage_sum( array( $j1, $j2 ) );
check_same( 'a line\'s sum counts each group\'s reserved fish no higher than its fish alive (2 held on 1 alive + none on 1 = 1 of 2)', array( 2, 1 ), array( $jsum['qty_live'], $jsum['reserved'] ) );
check_same( '… so the line says "1 of 2 reserved (#34261)", never "all 2 reserved"', '1 of 2 reserved (#34261)', Reserve::stage_text( $jsum, $now ) );
$fh_card    = Board_Lines::card( array( $j1, $j2 ) );
$fh_tank    = array( 'number' => 521 );
$fh_species = '';
$fh_qt      = true;
$fh_hold_on = false;
$origins    = array();
ob_start();
include FISHOTEL_MISC_PATH . 'includes/sections/clean-room/views/board-lines.php';
$jaw_html = (string) ob_get_clean();
check( '… on the tank card: one line, "2 groups", IN QT, its tag "1 of 2 reserved (#34261)" and no "all 2 reserved"', 1 === count( $fh_card['lines'] ) && false !== strpos( $jaw_html, '2 groups' ) && false !== strpos( $jaw_html, 'fh-cr-badge--in_qt' ) && false !== strpos( $jaw_html, '<span class="fh-cr-reserved">1 of 2 reserved (#34261)</span>' ) && false === strpos( $jaw_html, 'all 2 reserved' ) );

// 7.2 The rule's two guards.
$closed = rs_state( rs_stay( array( 'status' => 'closed', 'qty_live' => 1, 'reserved' => 1 ) ) );
check_same( 'a closed group has no fish alive to hold, whatever its row still counts: CLOSED, not "all reserved", 0 alive, 0 reserved', array( 'closed', false, false, 0, 0 ), array( $closed['key'], $closed['all'], $closed['part'], $closed['live'], $closed['reserved'] ) );
check_same( '… so Reserve::all_reserved() is false for it', false, Reserve::all_reserved( rs_stay( array( 'status' => 'closed', 'qty_live' => 1, 'reserved' => 1 ) ) ) );
$none = rs_state( rs_stay( array( 'qty_live' => 0, 'reserved' => 0 ) ) );
$none_sale = rs_state( rs_stay( array( 'qty_live' => 0, 'reserved' => 0, 'sale_ready' => true ) ) );
check_same( 'a group with no fish alive and nothing held is not RESERVED: cleared stays CLEARED, for sale stays READY', array( 'cleared', false, 'ready', false ), array( $none['key'], $none['all'], $none_sale['key'], $none_sale['all'] ) );
check_same( '… nor is it counted as reserved on the Board', array( 1, 1, 0 ), array_values( array_intersect_key( Admin::totals( array( array( 'status' => 'active', 'occupants' => array( rs_stay( array( 'qty_live' => 0 ) ), rs_stay( array( 'qty_live' => 0, 'sale_ready' => true ) ) ) ) ) ), array_flip( array( 'cleared', 'ready', 'reserved' ) ) ) ) );

// 7.3 A line's badge reads the whole line.
$two = array(
	'stays' => array(
		rs_stay( array( 'id' => 73, 'qty_live' => 2, 'reserved' => 1, 'reserved_orders' => array( '35041' ) ) ),
		rs_stay( array( 'id' => 74, 'qty_live' => 1, 'reserved' => 3 ) ),
	),
);
$bs  = method_exists( Board_Lines::class, 'badge_stay' ) ? Board_Lines::badge_stay( $two ) : array();
check_same( 'a line\'s badge is worked out from the line: fish alive and reserved summed (each group capped at its fish alive: 1 + 1), the first group\'s other fields', array( 3, 2, 73 ), array( $bs['qty_live'] ?? null, $bs['reserved'] ?? null, $bs['id'] ?? null ) );
check( '… and the card line draws its badge from it', false !== strpos( (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/views/board-lines.php' ), 'Admin::badge_html( Board_Lines::badge_stay( $fh_line ), false, false )' ) );

// 7.4 The Board's washed row (section 6's Board).
$li = static function ( $species ) use ( $board ) {
	return preg_match( '/<li class="([^"]*)">\s*<button type="button" class="fh-cr-cardline__name"[^>]*>' . preg_quote( $species, '/' ) . '</', $board, $m ) ? $m[1] : '';
};
check( 'the Board: the Clown Tang\'s line (every fish reserved) is washed purple: "is-reserved"', false !== strpos( $li( 'Invented Clown Tang' ), 'is-reserved' ) );
check( '… the Sandperch\'s (1 of 2) and the Angel\'s (none) are not', '' !== $li( 'Invented Sandperch' ) && false === strpos( $li( 'Invented Sandperch' ), 'is-reserved' ) && '' !== $li( 'Invented Angel' ) && false === strpos( $li( 'Invented Angel' ), 'is-reserved' ) );
check( '… and the stylesheet washes it in the badge\'s purple', 1 === preg_match( '/\.fh-cr-cardline\.is-reserved\s*\{[^}]*background:\s*rgba\(138, 79, 191/', (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/css/clean-room-admin.css' ) ) );

// 7.5 The Stays tab's "For sale now": only groups with a fish left to sell.
$more = array(
	// key => fish, product id, fish in the group, fish sold (Processing), sale date.
	'ff'   => array( 'Invented Firefish', 911, 3, 1, $past ),
	'free' => array( 'Invented Cardinal', 912, 2, 0, $past ),
);
foreach ( $more as $key => $c ) {
	$parent      = new Fh_Shop_Product( $c[1], $c[0], array( 'quarantined-fish' ) );
	$variation   = new Fh_Shop_Product( $c[1] + 1000, $c[0] . ' - Small', array(), $c[1], array( 'pa_size' => 'small' ) );
	$ids[ $key ] = rs_place( $store, 121, $c[0], $c[2], $c[1], $c[4] );
	if ( $c[3] > 0 ) {
		$orders[ $key ] = fh_shop_order( new WC_Order( ++$n, 'processing', array( '_fishotel_shipping_date' => Replay::add_days( $today, 3 ) ), time() - 3600 ) );
		$orders[ $key ]->add_item( $c[0] . ' - Small', $c[3], $variation, array( 'pa_size' => 'small' ) );
	}
}
rs_fresh();
$rows_of = static function ( array $filters ) use ( $store, $today, $settings ) {
	if ( ! method_exists( Admin::class, 'stays_tab_rows' ) ) {
		return array();
	}
	$out = array();
	foreach ( Admin::stays_tab_rows( $store, $filters, $today, $settings ) as $s ) {
		$out[ (int) $s['id'] ] = $s;
	}
	return $out;
};
$sale_rows = $rows_of( Admin::filters_from_request( array( 'ready' => '1' ) ) );
check_same( '"For sale now": the Firefish (2 of 3 free) and the Cardinal (nothing sold) are listed, the Foxface (sold out) is not', array( true, true, false ), array( isset( $sale_rows[ $ids['ff'] ] ), isset( $sale_rows[ $ids['free'] ] ), isset( $sale_rows[ $ids['ready'] ] ) ) );
$all_rows = $rows_of( Admin::filters_from_request( array() ) );
check_same( '… without the filter every open group is listed, each carrying what is held (Foxface 1, Firefish 1, Cardinal 0)', array( 1, 1, 0 ), array( (int) ( $all_rows[ $ids['ready'] ]['reserved'] ?? -1 ), (int) ( $all_rows[ $ids['ff'] ]['reserved'] ?? -1 ), (int) ( $all_rows[ $ids['free'] ]['reserved'] ?? -1 ) ) );
check( '… and the Stays tab reads its rows from it', false !== strpos( (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/class-admin.php' ), '$stays        = self::stays_tab_rows( $store, $filters, $today, $settings );' ) );
$off_settings = array_merge( $settings, array( Reserve::SETTING => false ) );
$off_rows     = method_exists( Admin::class, 'stays_tab_rows' ) ? Admin::stays_tab_rows( $store, Admin::filters_from_request( array( 'ready' => '1' ) ), $today, $off_settings ) : array();
check( '… with reserving switched off, "For sale now" lists every group whose sale date has come, as in 0.46.27 (nothing held)', in_array( $ids['ready'], array_map( 'intval', array_column( $off_rows, 'id' ) ), true ) && 0 === array_sum( array_map( 'intval', array_column( $off_rows, 'reserved' ) ) ) );

// 7.6 The product screen's box.
$box = method_exists( Admin::class, 'product_stays' ) ? Admin::product_stays( $store, 901, $today, $settings ) : array();
check_same( 'the product screen\'s box: the Clown Tang\'s group carries its reserved fish and wears RESERVED', array( 1, array( 'reserved', 'reserved' ) ), array( (int) ( $box[0]['reserved'] ?? -1 ), rs_badge( $box ? Admin::badge_html( $box[0] ) : '' ) ) );
$box_ff = method_exists( Admin::class, 'product_stays' ) ? Admin::product_stays( $store, 911, $today, $settings ) : array();
$counts = method_exists( Admin::class, 'product_box_counts' ) ? Admin::product_box_counts( $box_ff ) : array();
check_same( '… the Firefish\'s: READY, and its line of facts counts 2 for sale and 1 reserved (not 3 for sale)', array( 'ready', 2, 1 ), array( rs_badge( $box_ff ? Admin::badge_html( $box_ff[0] ) : '' )[0], $counts['for_sale'] ?? null, $counts['reserved'] ?? null ) );
$meta_box = static function ( $product_id ) use ( $store, $today, $settings ) {
	$stays        = Admin::product_stays( $store, $product_id, $today, $settings );
	$facts        = $store->product_facts( $product_id, $today, $settings );
	$board_url    = 'https://example.test/stays';
	$stock_notes  = array();
	$release_ts   = 0;
	$release_url  = '';
	$nonce_action = 'fh-test-' . $product_id;
	$fish_page    = '';
	ob_start();
	include FISHOTEL_MISC_PATH . 'includes/sections/clean-room/views/meta-box.php';
	return (string) ob_get_clean();
};
$box_html = $meta_box( 901 );
check( 'the box as it renders: the Clown Tang RESERVED with "all 1 reserved (#…)"; "0 for sale · 1 reserved"; it does not say "For sale now"', false !== strpos( $box_html, 'fh-cr-badge--reserved">reserved<' ) && 1 === preg_match( '/<span class="fh-cr-reserved">all 1 reserved \(#\d+\)<\/span>/', $box_html ) && 1 === preg_match( '/0 fish ready\s*·\s*1 fish reserved/', $box_html ) && false === strpos( $box_html, 'Ready now' ) );
$box_html = $meta_box( 904 );
check( '… the Foxface (for sale, sold out): RESERVED, "0 for sale · 1 reserved", "Every fish for sale is reserved" in place of "For sale now from …"', false !== strpos( $box_html, 'fh-cr-badge--reserved">reserved<' ) && 1 === preg_match( '/0 fish ready\s*·\s*1 fish reserved/', $box_html ) && false !== strpos( $box_html, 'Every fish that is ready is reserved' ) && false === strpos( $box_html, 'Ready now' ) );
$box_html = $meta_box( 911 );
check( '… the Firefish READY with "2 ready · 1 reserved (#…)"; "2 for sale · 1 reserved"', false !== strpos( $box_html, 'fh-cr-badge--ready' ) && 1 === preg_match( '/2 ready · 1 reserved \(#\d+\)/', $box_html ) && 1 === preg_match( '/2 fish ready\s*·\s*1 fish reserved/', $box_html ) );
$box_html = $meta_box( 912 );
check( '… the Cardinal (nothing sold): "2 for sale", no reserved count, no tag (as in 0.46.27)', 1 === preg_match( '/2 fish ready\s*<\/p>/', $box_html ) && false === strpos( $box_html, 'fh-cr-reserved' ) && false !== strpos( $box_html, 'Ready now' ) );
$admin_css = (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/css/clean-room-admin.css' );
check( '… on the product screen (wp-admin\'s light page) the tag has dark purple words on a pale purple ground — readable, not the dark Board\'s pale words', 1 === preg_match( '/\.fh-cr-metabox \.fh-cr-reserved\s*\{[^}]*color:\s*#4a1f75;[^}]*background:\s*#f1e8fa;/', $admin_css ) );
check( '… and the box reads them so', false !== strpos( (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/class-admin.php' ), '$stays = self::product_stays( $store, $product_id, $today, $settings );' ) );


// 8. Plain words (the wording pass): every tag explains itself, the counters say what they count.
echo "8. Plain words on the Board and in the box\n";
check( 'the Board explains its tags: "What the tags mean", each tag with its sentence', false !== strpos( $board, '<summary>What the tags mean</summary>' ) && false !== strpos( $board, '>in QT</span> In QT (quarantine): in a Spa tank, being treated.' ) && false !== strpos( $board, '>finished QT</span> Finished QT (quarantine): it is in a Clean Room tank, watched until its Ready to ship day.' ) && false !== strpos( $board, '>ready</span> Ready: its Ready to ship day has come and it stands in a Clean Room tank.' ) && false !== strpos( $board, '>reserved</span> Every fish is reserved' ) );
check( '… the counters say they count groups, and what "finished QT" means', false !== strpos( $board, '<strong>5</strong> groups finished QT' ) && false !== strpos( $board, '<strong>3</strong> groups reserved' ) && 1 === preg_match( '/<span class="fh-cr-chip" title="Finished QT \(quarantine\): it is in a Clean Room tank[^"]*"><strong>5<\/strong> groups finished QT/', $board ) );
check( '… and a card\'s badge carries its meaning as a tooltip', 1 === preg_match( '/<span title="Every fish is reserved for a customer&#039;s order or held by hand\.[^"]*" class="fh-cr-badge fh-cr-badge--reserved">reserved<\/span>/', $board ) );
check( '… no "stay", "cleared", "release" or "sale date" left in what the Board says', 0 === preg_match( '/\bcleared\b|\brelease|\bsale date|\bstays?\b(?! in their tank| in the tank| in its tank| in QT)/i', strip_tags( preg_replace( '#<(script|style)\b.*?</\1>#s', '', $board ) ) ), '' );
check( '… the page is called Systems', false !== strpos( $board, '<h1>Systems</h1>' ) && false === strpos( $board, '<h1>Clean Room</h1>' ) );
$box_html = $meta_box( 901 );
check( 'the box counts groups as groups and fish as fish, groups by the badge they show (as the Board\'s counters): "1 fish alive · 0 groups in QT · 0 groups finished QT · 0 fish ready · 1 fish reserved"', 1 === preg_match( '/1 fish alive<\/strong>\s*·\s*0 groups in QT\s*·\s*0 groups finished QT\s*·\s*0 fish ready\s*·\s*1 fish reserved/', $box_html ), $box_html );
check( '… and a group says the day it was received: "Received 10-23-26 · 1 alive"', 1 === preg_match( '/Received \d\d-\d\d-\d\d · 1 alive/', $box_html ) );
check( 'the phone says the same word as the Board: "in QT"', 'in QT' === Front_Desk::occupant( rs_stay( array( 'status' => 'in_qt', 'state_label' => 'in QT', 'cleared_date' => null ) ) )['stateLabel'] );

// 9. Where each label can appear: IN QT only in a Spa tank; a Clean Room tank reads FINISHED QT, then READY.
echo "9. IN QT only in a Spa tank — the label is true for where the fish stand\n";
$spa_qt = rs_stay( array( 'status' => 'in_qt', 'state_label' => 'in QT', 'cleared_date' => null, 'stand_area' => 'spa' ) );
check_same( 'a group in a Spa tank, in quarantine: IN QT', array( 'in_qt', 'in QT' ), rs_badge( Admin::badge_html( $spa_qt ) ) );
// Added with "Add fish already here" straight into a Clean Room tank, no finished-QT day given (or its day taken away by hand).
$clean_no_day = rs_stay( array( 'status' => 'in_qt', 'state_label' => 'in QT', 'cleared_date' => null, 'stand_area' => 'clean' ) );
$st           = Reserve::state( $clean_no_day );
check_same( 'a Clean Room group with status still "in_qt" and no day on record: FINISHED QT, "day not recorded" (its status and count unchanged)', array( 'in_qt', 'cleared', true, 'in_qt' ), array( $st['key'], $st['shown'], $st['unrecorded'], $clean_no_day['status'] ) );
check_same( '… its Board / Fish groups badge says FINISHED QT', array( 'cleared', 'finished QT' ), rs_badge( Admin::badge_html( $clean_no_day ) ) );
check( '… with "day not recorded" beside it, and what to do in its tooltip', false !== strpos( Admin::badge_html( $clean_no_day ), '>day not recorded</span>' ) && false !== strpos( Admin::badge_html( $clean_no_day ), 'set it with Finished QT' ) );
check_same( '… a Board line wears FINISHED QT too', 'cleared', Board_Lines::state_key( $clean_no_day ) );
$occ = Front_Desk::occupant( $clean_no_day );
check_same( '… and so does the phone, with "day not recorded"', array( 'cleared', 'finished QT', 'day not recorded' ), array( $occ['badge'], $occ['stateLabel'], $occ['unrecorded'] ) );
check_same( '… the export says it in words', 'finished QT (day not recorded)', Admin::state_cell( $clean_no_day ) );
check_same( '… and the Board counts it among the groups finished QT, not in QT', array( 0, 1 ), array( Admin::totals( array( array( 'occupants' => array( $clean_no_day ) ) ) )['in_qt'], Admin::totals( array( array( 'occupants' => array( $clean_no_day ) ) ) )['cleared'] ) );
// A group marked finished QT on a day nobody recorded ("Unknown").
$cleared_unknown = rs_stay( array( 'cleared_date' => null, 'cleared_unknown' => true, 'stand_area' => 'clean' ) );
check( 'finished QT on an unknown day: FINISHED QT with "day not recorded"', array( 'cleared', 'finished QT' ) === rs_badge( Admin::badge_html( $cleared_unknown ) ) && false !== strpos( Admin::badge_html( $cleared_unknown ), 'day not recorded' ) );
// Finished QT with its Ready to ship day set: the day is said beside the badge ("ready 12-08-26").
$watching = rs_stay( array( 'stand_area' => 'clean', 'sale_ready_date' => '2026-12-08' ) );
check_same( 'finished QT, Ready to ship day set: FINISHED QT, and "ready 12-08-26" with where the date comes from', array( 'cleared', 'ready 12-08-26' ), array( rs_badge( Admin::badge_html( $watching ) )[0], Admin::sale_words( $watching )['text'] ) );
// Its Ready to ship day came while it was still in the Spa.
$late = rs_stay( array( 'status' => 'in_qt', 'state_label' => 'ready', 'cleared_date' => null, 'sale_ready' => true, 'ready_in_spa' => true, 'sale_ready_date' => '2026-11-20', 'stand_area' => 'spa' ) );
$st   = Reserve::state( $late );
check_same( 'Ready to ship day come while still in a Spa tank: IN QT (where it stands), and none of its fish is ready — ready means the day has come AND the fish stand in a Clean Room tank', array( 'ready', 'in_qt', 0, false ), array( $st['key'], $st['shown'], Reserve::ready( $late ), Reserve::sellable( $late ) ) );
check( '… with the warning "Ready to ship day passed, still in the Spa" and what to do', false !== strpos( Admin::badge_html( $late ), '>Ready to ship day passed, still in the Spa</span>' ) && false !== strpos( Admin::badge_html( $late ), 'Move it to a Clean Room tank once its quarantine is done' ) );
check_same( '… the phone says the same', array( 'in_qt', 'in QT', true ), array( Front_Desk::occupant( $late )['badge'], Front_Desk::occupant( $late )['stateLabel'], Front_Desk::occupant( $late )['readyInSpa'] ) );
check_same( '… the Board counts it in QT, and flags it', array( 1, 0, 1 ), array( Admin::totals( array( array( 'occupants' => array( $late ) ) ) )['in_qt'], Admin::totals( array( array( 'occupants' => array( $late ) ) ) )['ready'], Admin::totals( array( array( 'occupants' => array( $late ) ) ) )['ready_in_spa'] ) );
// The same date passed, the status never moved, but it stands in a Clean Room tank: READY, never "still in QT".
$late_clean = array_merge( $late, array( 'stand_area' => 'clean' ) );
check( 'a ready group whose status still says in QT but stands in a Clean Room tank: READY, no "still in QT" warning, anywhere', array( 'ready', 'ready' ) === rs_badge( Admin::badge_html( $late_clean ) ) && false === strpos( Admin::badge_html( $late_clean ), 'still in QT' ) && false === Front_Desk::occupant( $late_clean )['readyInSpa'] && 0 === Admin::totals( array( array( 'occupants' => array( $late_clean ) ) ) )['ready_in_spa'] );
// Where the screen does not know the tank (a temporary tank read without its setup): the status alone, as before.
check_same( 'a group whose tank the screen does not know: the badge follows its status, as before', array( 'in_qt', 'in QT' ), rs_badge( Admin::badge_html( rs_stay( array( 'status' => 'in_qt', 'cleared_date' => null, 'area' => '' ) ) ) ) );
check_same( '… and it is never READY there, even once its day has come: FINISHED QT when that is on record, no fish ready', array( array( 'cleared', 'finished QT' ), 0 ), array( rs_badge( Admin::badge_html( rs_stay( array( 'sale_ready' => true, 'area' => '' ) ) ) ), Reserve::ready( rs_stay( array( 'sale_ready' => true, 'area' => '' ) ) ) ) );
check_same( 'a ready group in a Clean Room tank: READY', array( 'ready', 'ready' ), rs_badge( Admin::badge_html( rs_stay( array( 'sale_ready' => true, 'stand_area' => 'clean' ) ) ) ) );
check_same( 'the building\'s own area counts when the tank is not given (the Fish groups tab)', 'cleared', Reserve::state( rs_stay( array( 'status' => 'in_qt', 'cleared_date' => null, 'area' => 'clean' ) ) )['shown'] );

fh_finish();
