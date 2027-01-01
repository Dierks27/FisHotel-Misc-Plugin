<?php
/**
 * The Shop App's Board screen — App_Board: the whole tank overview of the
 * Systems Board tab, for a phone. Built from the Board's own pieces
 * (Store::room(), Layout::group(), Admin::totals(), Todo::headline(),
 * Board_Lines::card() / day_text() / badge_stay(), Reserve::state(),
 * Past_Due), never a second copy of their rules — so the two can never
 * disagree. Checked here against views/board.php rendered from the very
 * same room:
 *
 *   - the counts row: the same numbers, in the Board's order;
 *   - every system and every tank in the Board's order (Clean Room, Spa,
 *     Temporary; buildings; the top level before the bottom one);
 *   - each tank's lines: the same fish, sizes, counts, day numbers and the
 *     same badges (IN QT / FINISHED QT / READY / RESERVED / ON INVOICE
 *     (UNPAID)), ACTION NEEDED, "day not recorded";
 *   - the notes under each line as the Board tab prints them beside the
 *     line (who the fish are reserved for, whose unpaid invoice holds them,
 *     with the invoice's page — the Shop App sends that page only to
 *     somebody allowed to change things); never a hold's note, an e-mail
 *     address or anything only the opened line shows;
 *   - one set of rules: the Board tab and the app both draw the counts row
 *     and each system's line from Admin::summary_counts() / system_meta();
 *   - opening it writes nothing: the store is asked only to read.
 *
 * Invented fish and people only. No WordPress, no database: the in-memory store.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/app-board-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
if ( is_file( dirname( __DIR__ ) . '/class-app-board.php' ) ) {
	require_once dirname( __DIR__ ) . '/class-app-board.php';
}

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Admin_No_Product;
use FisHotel\Misc\Sections\Clean_Room\Admin_Temp;
use FisHotel\Misc\Sections\Clean_Room\App_Board;
use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Dose;
use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Layout;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Reserve_Shop;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Ship_Lines;
use FisHotel\Misc\Sections\Clean_Room\Sizes;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Temp_Tanks;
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
function ab_form_attribute( $name, $a, $b, $echo ) {
	$out = (string) $a === (string) $b ? ' ' . $name . '="' . $name . '"' : '';
	if ( $echo ) {
		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed attribute.
	}
	return $out;
}
if ( ! function_exists( 'selected' ) ) {
	function selected( $a, $b = true, $echo = true ) {
		return ab_form_attribute( 'selected', $a, $b, $echo );
	}
}
if ( ! function_exists( 'checked' ) ) {
	function checked( $a, $b = true, $echo = true ) {
		return ab_form_attribute( 'checked', $a, $b, $echo );
	}
}
if ( ! function_exists( 'disabled' ) ) {
	function disabled( $a, $b = true, $echo = true ) {
		return ab_form_attribute( 'disabled', $a, $b, $echo );
	}
}
if ( ! function_exists( 'wp_nonce_field' ) ) {
	function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $echo = true ) {
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( wp_create_nonce( $action ) ) . '">';
	}
}
class FST_Shipment {
	public static function get_by_order( $order_id ) {
		return array();
	}
}

$has = class_exists( App_Board::class );
check( 'the App_Board class is there (includes/sections/clean-room/class-app-board.php)', $has );
if ( ! $has ) {
	fh_finish();
}

$GLOBALS['fh_now'] = '2026-12-03 09:00:00';
$today             = '2026-12-03';
$store             = new Fake_Store();
$settings          = Settings::get();
$protocols         = Settings::protocols();

function ab_fresh() {
	Reserve_Shop::reset();
	Reserve_Shop::flush();
	Ship_Lines::flush();
}
function ab_place( Fake_Store $store, $tank_number, $species, $day, array $then = array(), $qty = 2 ) {
	global $today, $settings;
	$tank = $store->tank_by_number( $tank_number );
	$id   = $store->create_stay( array( 'species' => $species, 'checkin_date' => $day, 'tank_id' => (int) $tank['id'], 'size_slug' => $then['size'] ?? null, 'size_label' => $then['size_label'] ?? null ) );
	$store->record_event( $id, array( 'type' => 'arrival', 'qty' => $qty, 'to_tank_id' => (int) $tank['id'], 'event_at' => Front_Desk::event_at_for_date( $day, $today ) ), $today, $settings );
	if ( ! empty( $then['move'] ) ) {
		$store->record_event( $id, array( 'type' => 'move', 'from_tank_id' => (int) $tank['id'], 'to_tank_id' => (int) $store->tank_by_number( $then['move'][0] )['id'], 'event_at' => Store::site_noon_utc( $then['move'][1] ) ), $today, $settings );
	}
	if ( ! empty( $then['sale'] ) ) {
		$store->record_event( $id, array( 'type' => 'note', 'note' => Replay::NOTE_SALE_READY . $then['sale'], 'event_at' => gmdate( 'Y-m-d H:i:s' ) ), $today, $settings );
	}
	return $id;
}

// Several systems, Spa and Clean Room tanks, a group in each state.
$ids = array(
	'spa_goby'   => ab_place( $store, 521, 'Invented Spa Goby', '2026-11-13', array( 'sale' => '2026-12-20' ) ), // in QT, past due (move day passed)
	'spa_new'    => ab_place( $store, 511, 'Invented New Blenny', '2026-12-01', array(), 3 ),                    // in QT
	'cleared'    => ab_place( $store, 523, 'Invented Clean Wrasse', '2026-10-20', array( 'move' => array( 121, '2026-11-04' ), 'sale' => '2026-12-24' ) ), // finished QT
	'ready'      => ab_place( $store, 522, 'Invented Ready Angel', '2026-10-01', array( 'move' => array( 122, '2026-10-20' ), 'sale' => '2026-11-20' ), 4 ),
	'reserved'   => ab_place( $store, 524, 'Invented Sold Tang', '2026-10-01', array( 'move' => array( 221, '2026-10-20' ), 'sale' => '2026-11-20' ) ),
	'invoiced'   => ab_place( $store, 512, 'Invented Invoice Hawkfish', '2026-10-01', array( 'move' => array( 222, '2026-10-20' ), 'sale' => '2026-11-20' ) ),
	'second'     => ab_place( $store, 513, 'Invented Half Cardinal', '2026-10-01', array( 'move' => array( 222, '2026-10-20' ), 'sale' => '2026-11-20' ), 3 ),
);

ab_fresh();
$room  = $store->room( $today, $settings, $protocols );
$tanks = $room['tanks'];
// What the order hooks and the invoices hold, as the room hands it to every screen (Reserve::with_counts()):
// a customer's order, a hold by hand and an unpaid invoice — each naming a customer.
foreach ( $tanks as $t => $tank ) {
	foreach ( (array) $tank['occupants'] as $o => $stay ) {
		if ( (int) $stay['id'] === $ids['reserved'] ) {
			$tanks[ $t ]['occupants'][ $o ] = array_merge( $stay, array( 'reserved' => 2, 'reserved_orders' => array( '98765' ), 'reserved_holds' => array( array( 'id' => 7, 'who' => 'Invented Holder Person', 'qty' => 1, 'note' => 'paying Friday', 'created_at' => '2026-12-01 10:00:00' ) ) ) );
		}
		if ( (int) $stay['id'] === $ids['invoiced'] ) {
			$tanks[ $t ]['occupants'][ $o ] = array_merge( $stay, array( 'on_invoice' => 2, 'on_invoices' => array( array( 'invoice_id' => 55, 'qty' => 2, 'who' => 'Invented Buyer Person', 'date' => '2026-12-01', 'url' => 'https://example.test/wp-admin/post.php?post=55&action=edit', 'email' => 'buyer@example.test' ) ) ) );
		}
		if ( (int) $stay['id'] === $ids['second'] ) {
			$tanks[ $t ]['occupants'][ $o ] = array_merge( $stay, array( 'on_invoice' => 1, 'on_invoices' => array( array( 'invoice_id' => 56, 'qty' => 1, 'who' => 'Invented Second Buyer', 'date' => '2026-12-02', 'url' => 'https://example.test/wp-admin/post.php?post=56&action=edit' ) ) ) );
		}
	}
}
$todo      = is_array( $room['todo'] ) ? $room['todo'] : array( 'left' => 0, 'total' => 0 );
$buildings = $store->buildings();
$sizes     = Sizes::standard( $store, $settings )['sizes'];

/* ------------------------------------------------------------------ */
echo "1. The Board tab, rendered from this room\n";

$filters    = Admin::filters_from_request( array() );
$labels_url = 'https://example.test/labels';
$groups     = Layout::group( $buildings, $tanks );
$totals     = Admin::totals( $tanks );
$doses      = Dose::board_doses( $store->latest_doses() );
$temp       = Admin_Temp::board( $store, $tanks, $protocols, $today );
$origins    = Admin::origins( $store, $tanks );
$no_product = 2;
$flash      = '';
$tab        = 'board';
$tables_ok  = true;
$can_settings = false;
ob_start();
include FISHOTEL_MISC_PATH . 'includes/sections/clean-room/views/board.php';
$board = (string) ob_get_clean();
check( 'the Board rendered', false !== strpos( $board, 'fh-cr-summary' ) && false !== strpos( $board, 'fh-cr-tank__number' ) );

$app = App_Board::build(
	array(
		'tanks'      => $tanks,
		'buildings'  => $buildings,
		'todo'       => $todo,
		'sizes'      => $sizes,
		'settings'   => $settings,
		'protocols'  => $protocols,
		'today'      => $today,
		'no_product' => $no_product,
	)
);
check_same( 'a building\'s key, where its line on the app\'s Today opens the Board (0.46.45)', array( 'b' . (int) $store->tank_by_number( 521 )['building_id'], 'b' . (int) $store->tank_by_number( 621 )['building_id'] ), array_values( array_filter( array_map( static function ( $s ) { return in_array( $s['label'], array( 'Building 500', 'Building 600' ), true ) ? $s['key'] : ''; }, array_merge( ...array_column( $app['areas'], 'systems' ) ) ) ) ) );
check( 'App_Board::build() answers the screen', is_array( $app ) && isset( $app['counts'], $app['areas'] ) );

/* ------------------------------------------------------------------ */
echo "2. The counts row: the same numbers, in the Board's order\n";

$board_counts = array();
if ( preg_match( '/<div class="fh-cr-summary">(.*?)<span class="fh-cr-summary__meta">/s', $board, $m ) ) {
	preg_match_all( '/<(?:a|span) class="fh-cr-chip[^"]*"[^>]*>(.*?)<\/(?:a|span)>/s', $m[1], $chips );
	foreach ( $chips[1] as $chip ) {
		$board_counts[] = trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( str_replace( '&rarr;', '', $chip ) ), ENT_QUOTES, 'UTF-8' ) ) );
	}
}
$app_counts = array();
foreach ( (array) ( $app['counts'] ?? array() ) as $count ) {
	$app_counts[] = trim( ( null !== ( $count['n'] ?? null ) ? (int) $count['n'] . ' ' : '' ) . (string) $count['label'] );
}
check_same( 'every chip of the Board, the same words and numbers, the same order', $board_counts, $app_counts );
$keys = array_column( (array) ( $app['counts'] ?? array() ), 'key' );
foreach ( array( 'todo', 'in_qt', 'cleared', 'ready', 'reserved', 'on_invoice', 'past_due', 'no_product', 'live', 'empty' ) as $key ) {
	check( '… with ' . $key, in_array( $key, $keys, true ), $keys );
}
$by_key = array_column( (array) ( $app['counts'] ?? array() ), null, 'key' );
check_same( '… the numbers are Admin::totals() of the room', array( $totals['in_qt'], $totals['cleared'], $totals['ready'], $totals['reserved'], $totals['on_invoice'], $totals['past_due'], $totals['live'], $totals['empty'] ), array( $by_key['in_qt']['n'] ?? null, $by_key['cleared']['n'] ?? null, $by_key['ready']['n'] ?? null, $by_key['reserved']['n'] ?? null, $by_key['on_invoice']['n'] ?? null, $by_key['past_due']['n'] ?? null, $by_key['live']['n'] ?? null, $by_key['empty']['n'] ?? null ) );
check( '… and the to-do count opens the app\'s day\'s list', 'list' === ( $by_key['todo']['open'] ?? '' ) );
check_same( 'the day, as the Board says it', '12-03-26', $app['date'] ?? '' );

/* ------------------------------------------------------------------ */
echo "3. Every system and every tank, in the Board's order\n";

preg_match_all( '/<span class="fh-cr-tank__number">(\d+)<\/span>/', $board, $nums );
$board_order = array_map( 'intval', $nums[1] );
$app_order   = array();
$system_names = array();
foreach ( (array) ( $app['areas'] ?? array() ) as $area ) {
	foreach ( (array) $area['systems'] as $system ) {
		$system_names[] = $system['label'];
		foreach ( (array) $system['tanks'] as $tank ) {
			if ( empty( $tank['temp'] ) ) {
				$app_order[] = (int) $tank['number'];
			}
		}
	}
}
check_same( 'the rack tanks: the same tanks, the same order', $board_order, $app_order );
preg_match_all( '/<div class="fh-cr-building[^"]*">\s*<header class="fh-cr-building__head">\s*<h3>([^<]+)<\/h3>/', $board, $bn );
check_same( 'the systems: the same, in the same order', array_map( 'html_entity_decode', $bn[1] ), array_values( array_filter( $system_names, static function ( $name ) { return Layout::TEMP_LABEL !== $name; } ) ) );
check_same( 'the areas: Clean Room, Spa (the Board\'s order), each with its key for the Area filter', array( 'clean', 'spa' ), array_slice( array_column( (array) $app['areas'], 'key' ), 0, 2 ) );
check( '… and the Area filter offers the Board\'s areas', array( 'clean', 'spa' ) === array_slice( array_column( (array) ( $app['filters'] ?? array() ), 'key' ), 0, 2 ) );

/* ------------------------------------------------------------------ */
echo "4. Each card: the same lines, badges and days\n";

$card_of = static function ( $number ) use ( $board ) {
	$at = strpos( $board, '<span class="fh-cr-tank__number">' . (int) $number . '</span>' );
	if ( false === $at ) {
		return '';
	}
	$end = strpos( $board, 'fh-cr-tank__link', $at );
	return substr( $board, $at, $end - $at );
};
$app_tank = static function ( $number ) use ( $app ) {
	foreach ( (array) $app['areas'] as $area ) {
		foreach ( (array) $area['systems'] as $system ) {
			foreach ( (array) $system['tanks'] as $tank ) {
				if ( (int) $tank['number'] === (int) $number ) {
					return $tank;
				}
			}
		}
	}
	return null;
};
$mismatch = array();
foreach ( $board_order as $number ) {
	$card = $card_of( $number );
	preg_match_all( '/<button type="button" class="fh-cr-cardline__name"[^>]*>([^<]*)<\/button>\s*<span class="fh-cr-cardline__size">(?:<span class="fh-cr-size">([^<]*)<\/span>)?<\/span>\s*<span class="fh-cr-cardline__qty">&times;&nbsp;(\d+)<\/span>\s*<span class="fh-cr-cardline__day">([^<]*)<\/span>\s*<span class="fh-cr-cardline__state"><span[^>]*class="fh-cr-badge fh-cr-badge--([a-z_]+)"[^>]*>([^<]*)<\/span>/', $card, $lines, PREG_SET_ORDER );
	$from_board = array();
	foreach ( $lines as $line ) {
		$from_board[] = array( html_entity_decode( $line[1], ENT_QUOTES ), html_entity_decode( $line[2], ENT_QUOTES ), (int) $line[3], html_entity_decode( $line[4], ENT_QUOTES ), $line[5], html_entity_decode( $line[6], ENT_QUOTES ) );
	}
	$tank     = $app_tank( $number );
	$from_app = array();
	foreach ( (array) ( $tank['lines'] ?? array() ) as $line ) {
		$from_app[] = array( $line['species'], $line['size'], (int) $line['qty'], $line['day'], $line['badge'], $line['badgeLabel'] );
	}
	if ( $from_board !== $from_app ) {
		$mismatch[ $number ] = array( 'board' => $from_board, 'app' => $from_app );
	}
	$board_empty = false !== strpos( $card, 'fh-cr-tank__empty' );
	if ( $board_empty !== ! empty( $tank['empty'] ) ) {
		$mismatch[ $number ]['empty'] = array( $board_empty, $tank['empty'] ?? null );
	}
	$board_late = 1 === preg_match( '/<div class="fh-cr-tank[^"]*is-pastdue[^"]*">\s*<div class="fh-cr-tank__head">\s*<span class="fh-cr-tank__number">' . (int) $number . '</', $board );
	if ( $board_late !== ! empty( $tank['pastDue'] ) ) {
		$mismatch[ $number ]['pastDue'] = array( $board_late, $tank['pastDue'] ?? null );
	}
}
check( 'every card: the same fish, size, count, day and badge, line by line; empty and past-due the same', ! $mismatch, $mismatch );

$goby = $app_tank( 521 );
check( 'tank 521: the Spa goby, IN QT, day 21, ACTION NEEDED', 'Invented Spa Goby' === ( $goby['lines'][0]['species'] ?? '' ) && 'in_qt' === $goby['lines'][0]['badge'] && 'day 21' === $goby['lines'][0]['day'] && 'action needed' === $goby['lines'][0]['action'] && ! empty( $goby['pastDue'] ) );
$wrasse = $app_tank( 121 );
check( 'tank 121: the wrasse FINISHED QT', 'cleared' === ( $wrasse['lines'][0]['badge'] ?? '' ) && 'finished QT' === $wrasse['lines'][0]['badgeLabel'] );
$angel = $app_tank( 122 );
check( 'tank 122: the angel READY, × 4', 'ready' === ( $angel['lines'][0]['badge'] ?? '' ) && 4 === (int) $angel['lines'][0]['qty'] );
$tang = $app_tank( 221 );
check( 'tank 221: the tang RESERVED', 'reserved' === ( $tang['lines'][0]['badge'] ?? '' ) );
$hawk = $app_tank( 222 );
$hawk_line = null;
$half_line = null;
foreach ( (array) ( $hawk['lines'] ?? array() ) as $line ) {
	if ( 'Invented Invoice Hawkfish' === $line['species'] ) {
		$hawk_line = $line;
	}
	if ( 'Invented Half Cardinal' === $line['species'] ) {
		$half_line = $line;
	}
}
check( 'tank 222: the hawkfish ON INVOICE (UNPAID)', 'invoiced' === ( $hawk_line['badge'] ?? '' ) && 'on invoice (unpaid)' === $hawk_line['badgeLabel'] );
check( '… the cardinal READY with a second ON INVOICE (UNPAID) tag, as on the Board', 'ready' === ( $half_line['badge'] ?? '' ) && 'on invoice (unpaid)' === ( $half_line['second'] ?? '' ) && false !== strpos( $card_of( 222 ), 'fh-cr-badge--second' ) );
$pd_lines = \FisHotel\Misc\Sections\Clean_Room\Past_Due::today_lines( $tanks );
check( 'the Today page\'s "Action needed" line for the goby names its tank (521), so the app can open it', in_array( 521, array_map( static function ( $l ) { return (int) ( $l['tank'] ?? 0 ); }, $pd_lines ), true ) );
check( 'a card opens the app\'s own tank screen (the label address), nothing in wp-admin', Clean_Room::front_desk_url( 521 ) === ( $goby['url'] ?? '' ) );

/* ------------------------------------------------------------------ */
echo "5. The notes under each line, as the Board tab prints them\n";

$json      = (string) json_encode( $app );
$all_notes = array();
foreach ( $app['areas'] as $fh_area ) {
	foreach ( $fh_area['systems'] as $fh_system ) {
		foreach ( $fh_system['tanks'] as $fh_tank ) {
			foreach ( $fh_tank['lines'] as $fh_line ) {
				foreach ( (array) ( $fh_line['notes'] ?? array() ) as $fh_note ) {
					$all_notes[] = array( (int) $fh_tank['number'], $fh_note );
				}
			}
		}
	}
}
check( 'the lines carry notes', count( $all_notes ) > 0 );
$missing = array();
foreach ( $all_notes as $fh_pair ) {
	if ( false === strpos( $card_of( $fh_pair[0] ), esc_html( $fh_pair[1]['text'] ) ) ) {
		$missing[] = $fh_pair[0] . ': ' . $fh_pair[1]['text'];
	}
}
check( 'every note is printed on that tank\'s card on the Board tab, word for word', array() === $missing, $missing );
check( 'whose unpaid invoice holds the fish, as on the Board ("Invented Buyer Person")', false !== strpos( $json, 'Invented Buyer Person' ) && false !== strpos( $board, 'Invented Buyer Person' ) );
check( 'who they are reserved for ("#98765"), as on the Board', false !== strpos( $json, '98765' ) && false !== strpos( $board, '98765' ) );
$inv_urls = array();
foreach ( $all_notes as $fh_pair ) {
	if ( '' !== (string) ( $fh_pair[1]['url'] ?? '' ) ) {
		$inv_urls[] = $fh_pair[1]['url'];
	}
}
check( 'an invoice note carries its page (the Shop App keeps it only for somebody allowed to change things)', in_array( 'https://example.test/wp-admin/post.php?post=55&action=edit', $inv_urls, true ) );
foreach ( array( 'buyer@example.test', 'paying Friday' ) as $secret ) {
	check( 'never in the screen\'s data: "' . $secret . '" (only the opened line shows a hold\'s note; no e-mail at all)', false === strpos( $json, $secret ) );
}

/* ------------------------------------------------------------------ */
echo "6. Opening it writes nothing\n";

/** The store, asked only through this: every method name it is asked is written down. */
class AB_Watch {
	public $inner;
	public $asked = array();
	public function __construct( $inner ) {
		$this->inner = $inner;
	}
	public function __call( $name, $args ) {
		$this->asked[] = $name;
		return call_user_func_array( array( $this->inner, $name ), $args );
	}
}
ab_fresh();
$watch   = new AB_Watch( $store );
$options = $GLOBALS['fh_options'];
$before  = (string) json_encode( array( $store->stays, $store->events, $store->tanks ) );
$GLOBALS['fh_transients'] = array();
$collected = App_Board::collect( $watch, $today );
check( 'App_Board::collect() reads the room through the store it is given', is_array( $collected ) && ! empty( $collected['areas'] ) && in_array( 'room', $watch->asked, true ) );
$writes = array_values( array_filter( array_unique( $watch->asked ), static function ( $name ) { return 1 === preg_match( '/^(insert|update|delete|create|record|save|set|write|close|clear|add|remove|undo|move|claim|release|lock)/i', $name ); } ) );
check_same( 'the store is asked to write nothing', array(), $writes );
check( 'no group, event or tank changed', (string) json_encode( array( $store->stays, $store->events, $store->tanks ) ) === $before );
check( 'no option written', $options === $GLOBALS['fh_options'] );
check_same( 'the reads: the room, the buildings, the sizes, the last doses and the fish orders for the "no product" count — no read per card', array(), array_values( array_diff( array_unique( $watch->asked ), array( 'room', 'latest_doses', 'setup_doses', 'tanks', 'open_stays', 'closed_stays', 'buildings', 'latest_copper', 'day_logs', 'orders', 'order_lines', 'size_list', 'standard_sizes', 'reservations', 'holds', 'stay_tanks', 'item_reservations', 'tank_by_number', 'products', 'aliases', 'species_list', 'sizes', 'all_lines', 'lines', 'shown_holds' ) ) ) );

/* ------------------------------------------------------------------ */
echo "7. The Area filter and the words\n";

check_same( 'the Area filter: every area of the Board (Clean Room, Spa, Temporary)', array( 'Clean Room', 'Spa', 'Temporary' ), array_column( (array) ( $app['filters'] ?? array() ), 'label' ) );
check( 'the legend says what each tag means, in the Board\'s words', in_array( 'on invoice (unpaid)', array_column( (array) ( $app['legend'] ?? array() ), 'label' ), true ) && in_array( 'action needed', array_column( (array) ( $app['legend'] ?? array() ), 'label' ), true ) );
check( 'no "release" anywhere in its words', ! preg_match( '/releas/i', $json ) );

/* ------------------------------------------------------------------ */
echo "8. One set of rules: the Board tab and the app draw the counts row and each system's line from the same functions\n";

$view_src = (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/views/board.php' );
$app_src  = (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/class-app-board.php' );
check( 'the Board tab takes its counts row from Admin::summary_counts() (no list of its own)', false !== strpos( $view_src, 'Admin::summary_counts(' ) && false === strpos( $view_src, "_n( 'group in QT'" ) && false === strpos( $view_src, "'without a Ready to ship day'" ) );
check( '… and each system\'s line from Admin::system_meta()', false !== strpos( $view_src, 'Admin::system_meta(' ) && false === strpos( $view_src, "'%d group ready'" ) && false === strpos( $view_src, "'shared water (sump + skimmer)'" ) );
check( 'the app takes both from there too (no list of its own)', false !== strpos( $app_src, 'Admin::summary_counts(' ) && false !== strpos( $app_src, 'Admin::system_meta(' ) && false === strpos( $app_src, "_n( 'group in QT'" ) && false === strpos( $app_src, "'%d group ready'" ) );

$fh_quiet = array( 'in_qt' => 2, 'cleared' => 1, 'ready' => 0, 'reserved' => 0, 'on_invoice' => 0, 'past_due' => 0, 'ready_in_spa' => 1, 'no_sale_date' => 0, 'needs_id' => 0, 'live' => 9, 'empty' => 3, 'tanks' => 8 );
$fh_keys  = static function ( array $rows ) {
	return array_column( $rows, 'key' );
};
if ( method_exists( Admin::class, 'summary_counts' ) ) {
	$quiet = Admin::summary_counts( $fh_quiet, array( 'left' => 0, 'total' => 0 ), 0 );
	check_same( 'nothing reserved, on an invoice, past due, without a day, to identify or without a product: those chips are left out', array( 'todo', 'in_qt', 'cleared', 'ready', 'ready_in_spa', 'live', 'empty' ), $fh_keys( $quiet ) );
	$busy = Admin::summary_counts( array_merge( $fh_quiet, array( 'reserved' => 2, 'on_invoice' => 1, 'past_due' => 3, 'no_sale_date' => 4, 'needs_id' => 1 ) ), array( 'left' => 2, 'total' => 5 ), 5 );
	check_same( 'each one there when it counts something; past due takes the place of "still in the Spa"', array( 'todo', 'in_qt', 'cleared', 'ready', 'reserved', 'on_invoice', 'past_due', 'no_sale_date', 'needs_id', 'no_product', 'live', 'empty' ), $fh_keys( $busy ) );
	$busy_by = array_column( $busy, null, 'key' );
	check_same( '… with the Board\'s words', array( '2 groups reserved', '1 group on invoice (unpaid)', '3 past due', '4 without a Ready to ship day', '1 needs identifying', '5 fish with no product yet', '9 fish alive', '3 / 8 tanks empty' ), array_map( static function ( $k ) use ( $busy_by ) { return $busy_by[ $k ]['n'] . ' ' . $busy_by[ $k ]['label']; }, array( 'reserved', 'on_invoice', 'past_due', 'no_sale_date', 'needs_id', 'no_product', 'live', 'empty' ) ) );
} else {
	check( 'Admin::summary_counts() is there', false );
}

if ( method_exists( Admin::class, 'system_meta' ) ) {
	$fh_sys = array( 'id' => 0, 'system_gallons' => 120, 'status' => 'active' );
	$no_ready = Admin::system_meta( $fh_sys, array(), $protocols );
	check( 'a running system with nothing ready: its size, its plan and "0 groups in QT", no "ready"', false !== strpos( implode( ' · ', $no_ready ), '120 gal system' ) && in_array( '0 groups in QT', $no_ready, true ) && false === strpos( implode( ' · ', $no_ready ), 'ready' ), $no_ready );
	$angel_building = null;
	foreach ( $groups as $fh_area_group ) {
		foreach ( (array) $fh_area_group['buildings'] as $fh_entry ) {
			foreach ( (array) $fh_entry['tanks'] as $fh_t ) {
				if ( 122 === (int) $fh_t['number'] ) {
					$angel_building = $fh_entry;
				}
			}
		}
	}
	$with_ready = $angel_building ? Admin::system_meta( (array) $angel_building['building'], (array) $angel_building['tanks'], $protocols ) : array();
	check( 'the system of tank 122 (the angel is ready): "1 group ready" on its line', in_array( '1 group ready', $with_ready, true ), $with_ready );
	$soon = Admin::system_meta( array_merge( $fh_sys, array( 'status' => 'coming_soon' ) ), array(), $protocols );
	check( 'a system coming soon says so, and counts no groups', in_array( 'coming soon', $soon, true ) && false === strpos( implode( ' · ', $soon ), 'groups in QT' ) );
	$off = Admin::system_meta( array_merge( $fh_sys, array( 'status' => 'offline', 'system_gallons' => 0 ) ), array(), $protocols );
	check( 'an offline system with no gallons: "shared water (sump + skimmer)" and "offline"', 'shared water (sump + skimmer)' === ( $off[0] ?? '' ) && in_array( 'offline', $off, true ) );
} else {
	check( 'Admin::system_meta() is there', false );
}

preg_match_all( '/<header class="fh-cr-building__head">\s*<h3>[^<]*<\/h3>\s*<span class="fh-cr-building__meta">(.*?)<\/span>/s', $board, $bm );
$board_meta = array_map(
	static function ( $text ) {
		return trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( $text ), ENT_QUOTES, 'UTF-8' ) ) );
	},
	$bm[1]
);
$app_meta = array();
foreach ( (array) ( $app['areas'] ?? array() ) as $area ) {
	foreach ( (array) $area['systems'] as $system ) {
		if ( Layout::TEMP_LABEL !== $system['label'] ) {
			$app_meta[] = (string) $system['meta'];
		}
	}
}
check_same( 'every system\'s line: the same words on the Board tab and in the app', $board_meta, $app_meta );

/* ------------------------------------------------------------------ */
echo "9. The rest of each card, as the Board tab prints it: copper, what is due, no Ready to ship day, last dose, an empty system, a temporary tank's details\n";

$s9 = new Fake_Store();
$s9_spa  = ab_place( $s9, 521, 'Invented Copper Goby', '2026-11-28', array(), 2 );          // in the Spa, no Ready to ship day
$s9_rack = ab_place( $s9, 122, 'Invented Plain Angel', '2026-10-01', array( 'move' => array( 122, '2026-10-20' ), 'sale' => '2026-11-20' ) );
$s9_t521 = $s9->tank_by_number( 521 );
$s9->log_tank( (int) $s9_t521['id'], array( 'kind' => 'copper', 'value' => 2.4, 'note' => '' ) );
$s9->log_dose( 0, (int) $s9_t521['id'], 'metro', 500, 'mg', 'invented dose' );
// A building with no tanks yet: the Board says "No tanks yet." under it.
$s9_seed  = Layout::seed()[0];
$s9_next  = max( array_keys( $s9->buildings ) ) + 1;
$s9->buildings[ $s9_next ] = Store::hydrate_building( array_merge( $s9_seed, array( 'id' => $s9_next, 'number' => 400, 'name' => 'Invented Empty Building', 'tanks' => array(), 'sort_order' => 99 ) ) );
// A temporary tank set up in the first slot, with its details.
$s9_slot = null;
foreach ( Temp_Tanks::slots( $s9->tanks() ) as $fh_slot_tank ) {
	$s9_slot = $fh_slot_tank;
	break;
}
$s9_setup = $s9_slot ? $s9->insert_setup( array( 'tank_id' => (int) $s9_slot['id'], 'slot' => (int) ( $s9_slot['slot'] ?? Layout::slot_of( $s9_slot ) ), 'name' => 'Invented Hospital', 'purpose' => 'Invented purpose words', 'kind' => 'quarantine', 'gallons' => 20, 'template' => '', 'start_date' => '2026-11-29', 'note' => 'Invented tank note' ) ) : 0;
check( 'section 9 set up: a slot and a setup', $s9_slot && $s9_setup > 0 );
if ( $s9_slot ) {
	$s9->log_dose( 0, (int) $s9_slot['id'], 'metro', 200, 'mg', 'invented temp dose' );
}

ab_fresh();
$room9   = $s9->room( $today, $settings, $protocols );
$tanks   = $room9['tanks'];
$todo    = is_array( $room9['todo'] ) ? $room9['todo'] : array( 'left' => 0, 'total' => 0 );
$groups  = Layout::group( $s9->buildings(), $tanks );
$totals  = Admin::totals( $tanks );
$doses   = Dose::board_doses( $s9->latest_doses() );
$sizes   = Sizes::standard( $s9, $settings )['sizes'];
$temp    = Admin_Temp::board( $s9, $tanks, $protocols, $today );
$origins = Admin::origins( $s9, $tanks );
$no_product = 0;
ob_start();
include FISHOTEL_MISC_PATH . 'includes/sections/clean-room/views/board.php';
$board9 = (string) ob_get_clean();
$app9   = App_Board::collect( $s9, $today );
$json9  = (string) json_encode( $app9 );

$text9 = static function ( $html ) {
	return trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( (string) $html ), ENT_QUOTES, 'UTF-8' ) ) );
};
$card9 = static function ( $number ) use ( $board9 ) {
	$at = strpos( $board9, '<span class="fh-cr-tank__number">' . (int) $number . '</span>' );
	if ( false === $at ) {
		return '';
	}
	return substr( $board9, $at, strpos( $board9, 'fh-cr-tank__link', $at ) - $at );
};
$tank9 = static function ( $number ) use ( $app9 ) {
	foreach ( (array) ( $app9['areas'] ?? array() ) as $area ) {
		foreach ( (array) $area['systems'] as $system ) {
			foreach ( (array) $system['tanks'] as $tank ) {
				if ( (int) $tank['number'] === (int) $number ) {
					return $tank;
				}
			}
		}
	}
	return array();
};

check( 'the Board tab prints tank 521\'s copper ("Cu 2.4")', false !== strpos( $text9( $card9( 521 ) ), 'Cu 2.4' ), $text9( $card9( 521 ) ) );
$c521 = $tank9( 521 );
check_same( 'the app\'s card 521 carries the same copper words', 'Cu 2.4', (string) ( $c521['copper'] ?? '' ) );
check( '… with the Board\'s copper state (its colour)', isset( $c521['copperState'] ) && false !== strpos( $card9( 521 ), 'fh-cr-cu--' . ( $c521['copperState'] ?? 'x' ) ) );
$due_board = array();
if ( preg_match( '/<span class="fh-cr-todo__due">([^<]*)<\/span>/', $card9( 521 ), $fh_m ) ) {
	$due_board = $text9( $fh_m[1] );
}
check( 'the Board tab names what is due on tank 521 (the schedule\'s items)', is_string( $due_board ) && '' !== $due_board, $due_board );
check_same( '… the app\'s card the same words', $due_board, (string) ( $c521['due'] ?? '' ) );
check( 'the Board tab prints "No Ready to ship day set yet: 1" on tank 521', false !== strpos( $text9( $card9( 521 ) ), 'No Ready to ship day set yet: 1' ) );
check_same( '… the app\'s card the same words', 'No Ready to ship day set yet: 1', (string) ( $c521['noSale'] ?? '' ) );
check( '… with the Fish groups page it opens (the Shop App keeps it only for somebody allowed to change things)', Admin::tank_stays_url( 521, true ) === (string) ( $c521['noSaleUrl'] ?? '' ) );
$c122 = $tank9( 122 );
check( 'a card with a day set and no reading: no copper, no "No Ready to ship day"', '' === (string) ( $c122['copper'] ?? 'x' ) && '' === (string) ( $c122['noSale'] ?? 'x' ) && '' === (string) ( $c122['noSaleUrl'] ?? 'x' ) );

// Last dose, per system, as the Board's header prints it.
$sys9 = array();
foreach ( (array) ( $app9['areas'] ?? array() ) as $area ) {
	foreach ( (array) $area['systems'] as $system ) {
		$sys9[ $system['label'] ] = $system;
	}
}
preg_match_all( '/<header class="fh-cr-building__head">\s*<h3>([^<]*)<\/h3>.*?<\/header>/s', $board9, $heads, PREG_SET_ORDER );
$dose_board = array();
foreach ( $heads as $fh_h ) {
	if ( preg_match( '/<span class="fh-cr-building__doses">(.*?)<\/span>/s', $fh_h[0], $fh_d ) ) {
		$dose_board[ html_entity_decode( $fh_h[1], ENT_QUOTES ) ] = $text9( $fh_d[1] );
	}
}
check( 'the Board tab prints a "last dose:" line for the Spa system that was dosed', 1 === count( $dose_board ) && 0 === strpos( (string) reset( $dose_board ), 'last dose:' ), $dose_board );
$dose_app = array();
foreach ( $sys9 as $fh_label => $fh_sys ) {
	if ( '' !== (string) ( $fh_sys['doses'] ?? '' ) && Layout::TEMP_LABEL !== $fh_label ) {
		$dose_app[ $fh_label ] = (string) $fh_sys['doses'];
	}
}
check_same( '… the app: the same system, the same words', $dose_board, $dose_app );

// A system with no tanks yet.
check( 'the Board tab says "No tanks yet." under the empty building', false !== strpos( $board9, 'No tanks yet.' ) );
$empty_sys = $sys9['Invented Empty Building'] ?? ( function () use ( $sys9 ) {
	foreach ( $sys9 as $fh_label => $fh_sys ) {
		if ( false !== strpos( $fh_label, '400' ) ) {
			return $fh_sys;
		}
	}
	return array();
} )();
check( '… the app has that system, with no tanks and the same words', array() === (array) ( $empty_sys['tanks'] ?? array( 1 ) ) && 'No tanks yet.' === (string) ( $empty_sys['empty'] ?? '' ), $empty_sys );

// The temporary tank's details.
$temp_card_board = '';
if ( $s9_slot && preg_match( '/<div class="fh-cr-tank fh-cr-tank--temp[^"]*" data-tank="' . (int) $s9_slot['number'] . '".*?fh-cr-tank__link/s', $board9, $fh_tc ) ) {
	$temp_card_board = $text9( $fh_tc[0] );
}
check( 'the Board tab prints the temporary tank\'s card', '' !== $temp_card_board );
$tc = $s9_slot ? $tank9( (int) $s9_slot['number'] ) : array();
check( 'the app has the temporary tank', ! empty( $tc['temp'] ) );
foreach ( array( 'size' => 'its number and gallons', 'kind' => 'its kind', 'purpose' => 'what it is for', 'clock' => 'its schedule, day and since when', 'note' => 'its note', 'doses' => 'its last dose' ) as $fh_key => $fh_what ) {
	$fh_val = (string) ( $tc[ $fh_key ] ?? '' );
	check( 'temporary tank, ' . $fh_what . ': the app says it ("' . $fh_val . '") and the Board tab prints the same words', '' !== $fh_val && false !== strpos( $temp_card_board, $fh_val ), array( 'app' => $fh_val, 'board' => $temp_card_board ) );
}
check( '… "20 gal" among them', false !== strpos( (string) ( $tc['size'] ?? '' ), '20 gal' ) );
check( '… and its to-do in the Board\'s words when it has one', '' === (string) ( $tc['todo'] ?? '' ) || false !== strpos( $temp_card_board, (string) $tc['todo'] ) );
$temp_area = array();
foreach ( (array) ( $app9['areas'] ?? array() ) as $area ) {
	if ( Layout::TEMP_AREA === $area['key'] ) {
		$temp_area = $area;
	}
}
check( 'the Temporary area says how many slots are in use, in the Board\'s words', '' !== (string) ( $temp_area['sub'] ?? '' ) && false !== strpos( $text9( $board9 ), (string) $temp_area['sub'] ), $temp_area['sub'] ?? null );
foreach ( array( 'One set of rules: the Board tab' => 'views/board.php', '… and its Temporary block' => 'views/board-temp.php' ) as $fh_what => $fh_file ) {
	$fh_src = (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/' . $fh_file );
	check( $fh_what . ' prints copper, last dose and what is due from Admin\'s helpers (no copy of their words)', false !== strpos( $fh_src, 'Admin::copper_word(' ) && false !== strpos( $fh_src, 'Admin::dose_line(' ) && false !== strpos( $fh_src, 'Admin::due_text(' ) && false === strpos( $fh_src, "number_format( (float) \$fh_cu['value']" ) );
}
check( 'nothing from the stays\' own words leaks that the Board tab does not print', false === strpos( $json9, 'invented dose' ) || false !== strpos( $board9, 'invented dose' ) );

fh_finish();
