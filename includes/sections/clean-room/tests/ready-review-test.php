<?php
/**
 * The review of the "one rule for ready" step: the places that still read
 * "ready" by the day alone, and the guards no test held in place.
 *
 *   1. The product's Systems box: the sentence under the counts never names
 *      a Spa tank as "Ready now", and never says "every fish is on an
 *      invoice" while the rest simply stand in the Spa.
 *   2. The answer other code can ask for (Store::facts_from_stays()):
 *      ready_total and "next" follow the one rule.
 *   3. The CSV export reads a temporary tank as what it is set up as.
 *   4. What Requests may offer: the fish alive, who the held ones are held
 *      for, and "change nothing" when the holds cannot be read.
 *   5. The yellow stock notes: every "could be sold twice" line in a box
 *      that never grows past the screen; fish sold ahead on purpose.
 *   6. Words under the badge, a tank line, History.
 *
 * Invented fish and customers. No WordPress, no WooCommerce, no database.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/ready-review-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/fake-shop-orders.php';

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Reserve;
use FisHotel\Misc\Sections\Clean_Room\Reserve_Shop;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Ship_Lines;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

/** A group in a Clean Room tank whose Ready to ship day has come. */
function rv_stay( array $more = array() ) {
	return array_merge(
		array(
			'id'              => 9,
			'species'         => 'Invented Hawkfish',
			'product_id'      => 501,
			'size_slug'       => '',
			'qty_live'        => 2,
			'status'          => 'cleared',
			'sale_ready'      => true,
			'sale_ready_date' => '2026-11-30',
			'checkin_date'    => '2026-10-20',
			'ready_in_spa'    => false,
			'area'            => 'clean',
			'reserved'        => 0,
			'on_invoice'      => 0,
			'tank_number'     => 121,
			'tank_path'       => 'Clean Room · Building 100 · Tank 121',
		),
		$more
	);
}
/** The same fish still in a Spa tank; its Ready to ship day passed earlier still. */
function rv_spa( array $more = array() ) {
	return rv_stay(
		array_merge(
			array(
				'id'              => 8,
				'qty_live'        => 5,
				'status'          => 'in_qt',
				'ready_in_spa'    => true,
				'area'            => 'spa',
				'sale_ready_date' => '2026-11-23',
				'tank_number'     => 521,
				'tank_path'       => 'Spa · Building 500 · Tank 521',
			),
			$more
		)
	);
}
$has = static function ( $class, $method ) {
	return method_exists( $class, $method );
};

/* ------------------------------------------------------------------ */
echo "1. The product's Systems box: the sentence under the counts\n";

check( 'Admin::product_box_sentence() exists', $has( Admin::class, 'product_box_sentence' ) );
$say = static function ( array $stays ) use ( $has ) {
	return $has( Admin::class, 'product_box_sentence' ) ? (string) Admin::product_box_sentence( $stays ) : '';
};

// 5 in Spa tank 521 whose day passed 9 days ago, 2 in Clean Room tank 121 whose day came 2 days ago.
$text = $say( array( rv_spa(), rv_stay() ) );
check_contains( 'Spa group with the earlier day + Clean Room group: "Ready now" names the Clean Room tank', 'Ready now (Clean Room · Building 100 · Tank 121)', $text );
check( '… and never the Spa tank', false === strpos( $text, 'Tank 521' ) && false === strpos( $text, 'Ready now (Spa' ), $text );
check_contains( '… it says how many more are still in the Spa', '5 more are still in the Spa', $text );
check_same( 'one group ready, nothing in the Spa: only "Ready now (…)."', 'Ready now (Clean Room · Building 100 · Tank 121).', $say( array( rv_stay() ) ) );
// Two ready groups: the one whose day came first is named.
$text = $say( array( rv_stay( array( 'id' => 3, 'sale_ready_date' => '2026-12-01', 'tank_path' => 'Clean Room · Building 200 · Tank 222' ) ), rv_stay( array( 'id' => 4, 'sale_ready_date' => '2026-11-28', 'tank_path' => 'Clean Room · Building 200 · Tank 221' ) ) ) );
check_contains( 'two ready groups: the one whose day came first is named', 'Tank 221', $text );
// A ready group sold out is not "Ready now": the next one with a fish free is.
$text = $say( array( rv_stay( array( 'id' => 3, 'reserved' => 2, 'tank_path' => 'Clean Room · Building 100 · Tank 111' ) ), rv_stay( array( 'id' => 4, 'tank_path' => 'Clean Room · Building 100 · Tank 112' ) ) ) );
check_contains( 'a ready group sold out is skipped: the one with a fish free is named', 'Ready now (Clean Room · Building 100 · Tank 112)', $text );

// 5 in the Spa, day passed, one of them on an unpaid invoice: four are free — in the Spa.
$text = $say( array( rv_spa( array( 'on_invoice' => 1 ) ) ) );
check( 'fish in the Spa, one on an unpaid invoice: never "None left to sell: every fish is reserved… or held for an invoice"', false === strpos( $text, 'every fish' ) && false === strpos( $text, 'None left to sell' ), $text );
check_contains( '… it says they are still in the Spa', 'still in the Spa', $text );
check_contains( '… and when they are ready', 'once they stand in a Clean Room tank', $text );

// 1 in the Clean Room on an unpaid invoice, 10 more in the Spa on no invoice (received 3 days ago).
$text = $say( array( rv_stay( array( 'qty_live' => 1, 'on_invoice' => 1 ) ), rv_spa( array( 'qty_live' => 10, 'sale_ready' => false, 'ready_in_spa' => false, 'sale_ready_date' => '2026-12-20' ) ) ) );
check( 'the one ready fish is on an invoice, ten more are in the Spa: it does not say "every fish"', false === strpos( $text, 'None left to sell: every fish is' ), $text );
check_contains( '… it says the ready ones are held', 'every fish that is ready is reserved for an order or held for an invoice that is not paid yet', $text );
check_contains( '… and that 10 more are still in the Spa', '10 more are still in the Spa', $text );
check_contains( 'every ready fish reserved for orders: they stay until their order ships', 'Every fish that is ready is reserved', $say( array( rv_stay( array( 'reserved' => 2 ) ) ) ) );

// Only fish in the Spa whose day passed.
check_contains( 'only fish in the Spa whose day has passed: "None ready yet … still in the Spa"', 'None ready yet: the Ready to ship day has come, but these fish are still in the Spa.', $say( array( rv_spa() ) ) );
// A temporary tank with nothing set up: the room is not known — never "still in the Spa".
$text = $say( array( rv_stay( array( 'area' => 'temp', 'tank_number' => 901, 'tank_path' => 'Temporary · Tank 901' ) ) ) );
check( 'a tank whose room Systems does not know: not "still in the Spa"', false === strpos( $text, 'still in the Spa' ), $text );
check_contains( '… it says the room is not known', 'does not know which room', $text );
// Before the day; no day at all.
check_same( 'before the day: "Next ready" with the day and the tank', 'Next ready 12-20-26 (Spa · Building 500 · Tank 521).', $say( array( rv_spa( array( 'sale_ready' => false, 'ready_in_spa' => false, 'sale_ready_date' => '2026-12-20' ) ) ) ) );
check_contains( 'no Ready to ship day set: it says so, and where to set it', 'No Ready to ship day set yet', $say( array( rv_spa( array( 'sale_ready' => false, 'ready_in_spa' => false, 'sale_ready_date' => null ) ) ) ) );
check_same( 'no fish alive: nothing', '', $say( array( rv_stay( array( 'status' => 'closed', 'qty_live' => 0 ) ) ) ) );

// The counts above it: a READY group is counted as such ("0 groups finished QT · 4 fish ready" read as "nothing finished").
$box = Admin::product_box_counts( array( rv_stay(), rv_stay( array( 'id' => 10 ) ), rv_spa() ) );
check_same( 'the counts: 2 groups READY, 1 IN QT, 4 fish ready', array( 2, 1, 4 ), array( $box['groups']['ready'], $box['groups']['in_qt'], $box['for_sale'] ) );
$view = (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/views/meta-box.php' );
check( 'the box prints the sentence from product_box_sentence() (not from the earliest day alone)', false !== strpos( $view, 'Admin::product_box_sentence( $stays )' ) && false === strpos( $view, "\$facts['next']['tank']" ) );
check( '… and the number of groups that are READY', false !== strpos( $view, "\$fh_box['groups']['ready']" ) );
check( '… and no longer promises "From this date on the group counts as ready to ship here"', false === strpos( $view, 'From this date on the group counts as ready to ship here' ) );
$board = (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/views/board.php' );
check( 'Board → "What the tags mean": Ready to ship says "and it stands in a Clean Room tank"', false === strpos( $board, 'from this day its fish may be sold and shipped; its tag then reads READY' ) );

/* ------------------------------------------------------------------ */
echo "\n2. The answer other code can ask for: ready_total and \"next\" follow the one rule\n";

$facts = Store::facts_from_stays( array( rv_spa(), rv_stay() ) );
check_same( 'ready_total counts the 2 in the Clean Room, not the 5 in the Spa', 2, $facts['ready_total'] );
check_same( '"next" is the group that is ready (in the Clean Room), not the Spa group with the earlier day', 'Clean Room · Building 100 · Tank 121', $facts['next']['tank'] ?? null );
check_same( '"next" says it is ready by the one rule', true, $facts['next']['ready'] ?? null );
$facts = Store::facts_from_stays( array( rv_spa() ) );
check_same( 'only Spa fish whose day passed: ready_total 0', 0, $facts['ready_total'] );
check_same( '… "next" is that group: its day has come (sale_ready), but it is not ready', array( true, false ), array( $facts['next']['sale_ready'] ?? null, $facts['next']['ready'] ?? null ) );
check_same( 'live_total is every fish alive, as before', 5, $facts['live_total'] );

/* ------------------------------------------------------------------ */
echo "\n3. The CSV export reads a temporary tank as what it is set up as\n";

class FST_Shipment {
	public static function get_by_order( $order_id ) {
		return array();
	}
}
$GLOBALS['fh_now'] = '2026-12-02 09:00:00';
$today             = (string) current_time( 'Y-m-d' );
$settings          = Settings::get();
add_filter( 'fishotel_cleanroom_batch_present', 'rv_true' );
function rv_true() {
	return true;
}
$GLOBALS['rv_open'] = array();
add_filter( 'fishotel_cleanroom_invoice_holds', 'rv_lookup', 10, 2 );
function rv_lookup( $rows, $stay_ids ) {
	if ( ! empty( $GLOBALS['rv_throw'] ) ) {
		throw new \RuntimeException( 'the invoices table went away' );
	}
	$out = array();
	foreach ( $GLOBALS['rv_open'] as $r ) {
		if ( in_array( (int) $r['stay_id'], array_map( 'intval', (array) $stay_ids ), true ) ) {
			$out[] = $r;
		}
	}
	return $out;
}
function rv_fresh() {
	Reserve_Shop::reset();
	Reserve_Shop::flush();
	Ship_Lines::flush();
}
/** A group in a tank: received 40 days ago; $finished = Finished QT on record; $sale = its Ready to ship day. */
function rv_place( Fake_Store $store, $tank_number, $species, $qty, $product, $sale, $finished = true ) {
	global $today, $settings;
	$tank = $store->tank_by_number( $tank_number );
	$date = Replay::add_days( $today, -40 );
	$id   = $store->create_stay( array( 'species' => $species, 'checkin_date' => $date, 'tank_id' => (int) $tank['id'], 'product_id' => $product, 'size_slug' => 'small', 'size_label' => 'Small' ) );
	$store->record_event( $id, array( 'type' => 'arrival', 'qty' => $qty, 'to_tank_id' => (int) $tank['id'], 'event_at' => Front_Desk::event_at_for_date( $date, $today ) ), $today, $settings );
	if ( $finished ) {
		$store->record_event( $id, array( 'type' => 'clear', 'note' => Replay::NOTE_CLEARED . Replay::add_days( $today, -20 ), 'event_at' => Front_Desk::event_at_for_date( Replay::add_days( $today, -20 ), $today ) ), $today, $settings );
	}
	$store->record_event( $id, array( 'type' => 'note', 'note' => Replay::NOTE_SALE_READY . $sale, 'event_at' => gmdate( 'Y-m-d H:i:s' ) ), $today, $settings );
	return $id;
}

$store  = new Fake_Store();
$past   = Replay::add_days( $today, -5 );
$slot_c = $store->tank_by_number( 903 );
$slot_q = $store->tank_by_number( 901 );
$store->insert_setup( array( 'tank_id' => (int) $slot_c['id'], 'slot' => 3, 'kind' => 'clean', 'start_date' => $today ) );
$store->insert_setup( array( 'tank_id' => (int) $slot_q['id'], 'slot' => 1, 'kind' => 'quarantine', 'start_date' => $today ) );
$temp_c = rv_place( $store, 903, 'Invented Holding Fish', 2, 967, $past );
$temp_q = rv_place( $store, 901, 'Invented Hospital Fish', 2, 966, $past, false );
check( 'Admin::csv_stays() exists', $has( Admin::class, 'csv_stays' ) );
$rows = array();
foreach ( $has( Admin::class, 'csv_stays' ) ? Admin::csv_stays( $store, false, $today, $settings ) : array() as $s ) {
	$rows[ (int) $s['id'] ] = Admin::state_cell( $s );
}
check_contains( 'a group in a temporary tank set up as CLEAN reads Ready in the export, as on the Board', 'Ready', (string) ( $rows[ $temp_c ] ?? '' ) );
check( '… and one in a temporary QUARANTINE tank reads In QT', 0 === stripos( (string) ( $rows[ $temp_q ] ?? '' ), 'in qt' ), (string) ( $rows[ $temp_q ] ?? '' ) );
$src = (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/class-admin.php' );
check( 'the download uses csv_stays()', false !== strpos( $src, 'self::write_csv( $out, self::csv_stays(' ) );

/* ------------------------------------------------------------------ */
echo "\n4. What Requests may offer: the fish alive, who holds them, and nothing on a failed read\n";

$g = array(
	'inv'  => rv_place( $store, 121, 'Invented Coralfish', 1, 962, $past ), // Clean Room, ON INVOICE (UNPAID).
	'held' => rv_place( $store, 122, 'Invented Anthias', 2, 965, $past ),   // Clean Room, 1 of 2 held by hand for an account.
	'free' => rv_place( $store, 121, 'Invented Goby', 3, 961, $past ),
);
foreach ( array( 961, 962, 965, 966, 967 ) as $p ) {
	new Fh_Shop_Product( $p, 'Invented ' . $p, array( 'quarantined-fish' ) );
}
$GLOBALS['fh_users']                           = array( 41 => (object) array( 'ID' => 41, 'user_email' => 'ana@example.test', 'display_name' => 'anas' ) );
$GLOBALS['fh_user_meta'][41]                   = array( 'billing_first_name' => 'Ana', 'billing_last_name' => 'Sample', 'billing_email' => 'ana@example.test' );
$GLOBALS['fh_current_user']                    = 7; // May see the shop's customers, so a hold can be tied to an account.
$GLOBALS['fh_user_caps']['edit_shop_orders'][] = 7;
function get_userdata( $id ) {
	return $GLOBALS['fh_users'][ (int) $id ] ?? false;
}
$GLOBALS['rv_open']      = array(
	array( 'stay_id' => $g['inv'], 'invoice_id' => 801, 'qty' => 1, 'who' => 'Maria Testwell', 'date' => '2026-12-01', 'url' => 'https://example.test/i/801', 'customer_id' => 55, 'email' => 'Maria@Example.test' ),
);
rv_fresh();
$made = Reserve_Shop::hold_create( $store, $settings, array( 'stay_id' => $g['held'], 'qty' => 1, 'who' => 'Ana Sample', 'user_id' => 41, 'email' => 'ana@example.test', 'by' => 1 ) );
check( 'setup: 1 fish held by hand', ! empty( $made['ok'] ), wp_json_encode( $made ) );
rv_fresh();
$stays = array();
foreach ( $g as $id ) {
	$stays[] = $store->stay( $id, $today, $settings );
}
$offer = Reserve_Shop::offer( $store, $settings, $stays, $today );
check_same( 'a fish on an unpaid invoice: 0 free, 1 alive', array( 0, 1 ), array( $offer[ $g['inv'] ]['free'] ?? null, $offer[ $g['inv'] ]['alive'] ?? null ) );
$for = (array) ( $offer[ $g['inv'] ]['held_for'] ?? array() );
check_same( '… and it says for whom the invoice holds it (their account, their e-mail in small letters)', array( array( 'user_id' => 55, 'email' => 'maria@example.test', 'qty' => 1 ) ), $for );
$for = (array) ( $offer[ $g['held'] ]['held_for'] ?? array() );
check_same( '1 of 2 held by hand: 1 free, 2 alive', array( 1, 2 ), array( $offer[ $g['held'] ]['free'] ?? null, $offer[ $g['held'] ]['alive'] ?? null ) );
check_same( '… held for that account', array( 41, 1 ), array( $for[0]['user_id'] ?? null, $for[0]['qty'] ?? null ) );
check_same( 'a group nobody holds: nothing held for anybody', array( 3, 3, array() ), array( $offer[ $g['free'] ]['free'] ?? null, $offer[ $g['free'] ]['alive'] ?? null, $offer[ $g['free'] ]['held_for'] ?? null ) );

// The invoice holds cannot be read: no answer at all (never "every fish is free").
rv_fresh();
$GLOBALS['rv_throw'] = true;
$threw               = false;
try {
	$bad = Reserve_Shop::offer( $store, $settings, $stays, $today );
} catch ( \Throwable $e ) {
	$threw = true;
	$bad   = null;
}
$GLOBALS['rv_throw'] = false;
check( 'the unpaid invoices cannot be read: offer() gives no answer (it throws) — it never answers "1 free, ready" for the invoiced fish', $threw && null === $bad, wp_json_encode( $bad ) );
rv_fresh();
check_same( '… and the next read is right again', 0, Reserve_Shop::offer( $store, $settings, $stays, $today )[ $g['inv'] ]['free'] ?? null );
// The same when the Invoices section's own lookup fails (its table gone, a database error): no answer.
if ( ! class_exists( '\\FisHotel\\Misc\\Sections\\Invoices\\Store', false ) ) {
	eval( 'namespace FisHotel\\Misc\\Sections\\Invoices; class Store { public static $throw = false; public static function ready() { return true; } public function stay_holds( array $ids ) { if ( self::$throw ) { throw new \\RuntimeException( "the invoices table went away" ); } return array(); } }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- a two-method stand-in in another namespace.
}
rv_fresh();
\FisHotel\Misc\Sections\Invoices\Store::$throw = true;
$threw = false;
try {
	$bad = Reserve_Shop::offer( $store, $settings, $stays, $today );
} catch ( \Throwable $e ) {
	$threw = true;
	$bad   = null;
}
\FisHotel\Misc\Sections\Invoices\Store::$throw = false;
check( 'the Invoices section cannot read its holds: offer() gives no answer either', $threw && null === $bad, wp_json_encode( $bad ) );
rv_fresh();
check_same( '… and afterwards it answers again (a failed read is not remembered)', array( 0, 3 ), array( Reserve_Shop::offer( $store, $settings, $stays, $today )[ $g['inv'] ]['free'] ?? null, Reserve_Shop::offer( $store, $settings, $stays, $today )[ $g['free'] ]['free'] ?? null ) );

/* ------------------------------------------------------------------ */
echo "\n5. The yellow stock notes\n";

$row = static function ( $stock, $product = 501, $label = 'Invented Goby' ) {
	return array(
		'product_id' => $product,
		'size_slug'  => '',
		'label'      => $label,
		'stock'      => $stock,
	);
};
// An invoice for 3 fish of a Spa group that has 1 left (2 died): the 2 it holds beyond that group come off the Clean Room fish.
$mix    = array( rv_stay( array( 'id' => 11, 'qty_live' => 4 ) ), rv_spa( array( 'id' => 12, 'qty_live' => 1, 'sale_ready' => false, 'ready_in_spa' => false ) ) );
$counts = array( 12 => array( 'qty' => 0, 'orders' => array(), 'holds' => array(), 'on_invoice' => 3, 'on_invoices' => array( array( 'invoice_id' => 5, 'qty' => 3, 'who' => 'Maria Testwell' ) ) ) );
$warn   = Reserve::stock_warnings( array( $row( 4 ) ), Reserve::with_counts( $mix, $counts ), $counts );
check_same( 'shop 4, 4 in the Clean Room, an invoice holding 2 more than its Spa group has: the shop has 2 too many', array( 'over', true ), array( $warn[0]['kind'] ?? '', false !== strpos( $warn[0]['text'] ?? '', 'The shop has 2 more for sale than the tanks can cover' ) ) );

// Fish sold ahead on purpose: the line does not order the owner to undo it.
$ahead = Reserve::stock_warnings( array( $row( 3 ) ), array( rv_spa( array( 'id' => 13, 'qty_live' => 3, 'sale_ready' => false, 'ready_in_spa' => false ) ) ), array() );
check_contains( 'shop 3, all 3 fish still in quarantine: the line says they are not counted', '3 more are still in quarantine and are not counted', $ahead[0]['text'] ?? '' );
check_contains( '… and what to do when they are sold ahead on purpose', 'on purpose', $ahead[0]['text'] ?? '' );
check( '… it no longer only says "Lower the stock on the product to match"', false === strpos( $ahead[0]['text'] ?? '', 'Lower the stock on the product to match, or check' ), $ahead[0]['text'] ?? '' );

// The box on Fish groups: every "could be sold twice" line, in a box that scrolls instead of pushing the list off the screen.
check( 'Admin::stock_box_html() exists', $has( Admin::class, 'stock_box_html' ) );
$notes = array();
for ( $i = 1; $i <= 30; $i++ ) {
	$notes[] = array( 'product_id' => 800 + $i, 'label' => 'Over ' . $i, 'kind' => 'over', 'text' => 'The shop has 1 more for sale than the tanks can cover (…).' );
}
for ( $i = 1; $i <= 14; $i++ ) {
	$notes[] = array( 'product_id' => 600 + $i, 'label' => 'Under ' . $i, 'kind' => 'under', 'text' => 'The tanks have 1 more than the shop has for sale (…).' );
}
$html = $has( Admin::class, 'stock_box_html' ) ? (string) Admin::stock_box_html( $notes ) : '';
check_same( '30 "could be sold twice" lines: every one is in the box', 30, substr_count( $html, '>Over ' ) );
check_contains( '… under a heading that counts them', '30 fish could be sold twice', $html );
check( '… as a list inside a box that scrolls (it never pushes the groups off the screen)', false !== strpos( $html, 'fh-cr-stock-box' ) && false !== strpos( $html, '<ul' ) && 30 <= substr_count( $html, '<li' ) );
check( '… the box is never taller than 260 px, its own padding included', false !== strpos( $html, 'max-height:260px;overflow:auto;box-sizing:border-box' ) );
check_same( '… no "tanks have more" line is shown beside 30 of the other kind', 0, substr_count( $html, '>Under ' ) );
check_contains( '… and it says how many more lines there are', 'And 14 more lines like these are not shown', $html );
$html = $has( Admin::class, 'stock_box_html' ) ? (string) Admin::stock_box_html( array_slice( $notes, 30, 3 ) ) : '';
check( 'three "tanks have more" lines and nothing else: all three, no heading about "sold twice", no "more"', 3 === substr_count( $html, '>Under ' ) && false === strpos( $html, 'could be sold twice' ) && false === strpos( $html, 'more lines like these' ), $html );
check_same( 'no notes: no box', '', $has( Admin::class, 'stock_box_html' ) ? (string) Admin::stock_box_html( array() ) : 'x' );
$view = (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/views/stays.php' );
check( 'the Fish groups tab draws the box with stock_box_html()', false !== strpos( $view, 'Admin::stock_box_html(' ) );

/* ------------------------------------------------------------------ */
echo "\n6. Words under the badge, a tank line, History\n";

// A group with one fish on an invoice and the rest free: "N ready" only when it can be sold (the one rule).
check_same( 'Clean Room group, 1 of 2 on an invoice: "1 ready" beside the invoice tag', '1 ready', Reserve::stage_text( rv_stay( array( 'on_invoice' => 1 ) ) ) );
check_same( 'the same group still in the Spa (day passed): no "1 ready"', '', Reserve::stage_text( rv_spa( array( 'qty_live' => 2, 'on_invoice' => 1 ) ) ) );
// A tank line made of two groups: it stands "clean" only when every group does.
check_same( 'a tank line with one group in the Spa stands in the Spa', 'spa', Reserve::stage_sum( array( rv_stay(), rv_spa() ) )['stand_area'] );
check_same( 'a tank line whose groups all stand in the Clean Room stands there', 'clean', Reserve::stage_sum( array( rv_stay(), rv_stay( array( 'id' => 10 ) ) ) )['stand_area'] );
check_same( 'a tank line with a group of no known room: not known', '', Reserve::stage_sum( array( rv_stay(), rv_stay( array( 'id' => 10, 'area' => 'temp' ) ) ) )['stand_area'] );
// History.
check_same( 'History: half of a split group is tagged "Split", not "Received"', 'Split', Admin::event_tag( array( 'type' => 'arrival', 'qty' => 2, 'note' => 'split from #12' ) ) );
check_same( 'History: a normal arrival is tagged "Received"', 'Received', Admin::event_tag( array( 'type' => 'arrival', 'qty' => 5, 'note' => '' ) ) );
$text = Admin::event_text( array( 'type' => 'arrival', 'qty' => 5, 'to_tank_number' => 521, 'note' => '' ) );
check_same( 'History: the sentence beside "Received" uses the same word', '5 received into Tank 521', $text );
check( '… never "arrived"', false === strpos( $text, 'arrived' ) );

fh_finish();
