<?php
/**
 * ACTION NEEDED — a group is PAST DUE when a planned day has passed
 * without the real event being recorded (Past_Due). Staff screens only:
 * the customers' pills are not touched. Customers read two days, Received
 * and "Finished QT" — which for them is the Ready to ship day; they never
 * read the Clean Room day, real or planned.
 *
 *   (a) still in a Spa tank after its planned Clean Room move day
 *       (Line_Dates_Shop::plan_for(); a staff day no customer reads);
 *   (b) its Ready to ship day has come while it is still in a Spa tank
 *       (what was "Ready to ship day passed, still in the Spa");
 *   (c) no Ready to ship day set, and the suggested day has passed;
 *   (d) in a Clean Room tank with no Finished QT day on record — grouped
 *       into ONE Today line with a count.
 * Never: a closed group, a group with no fish left, a group with no
 * Received day. Worked out when the screen is drawn (nothing stored); it
 * goes away once the real day is recorded (moving the fish to a Clean
 * Room tank records Finished QT) or the day is changed.
 *
 * Shown on: the Systems tank cards (red border and tint, an ACTION NEEDED
 * tag beside the badge), the counters ("N past due", a link that filters
 * the Fish groups tab to them), the Fish groups tab's rows (and its
 * filter), Systems' To do tab, the phone's tank screen, the product
 * screen's Systems box, the "What the tags mean" legend and the Today
 * page (under Fish room, one line per group, linked to the group).
 *
 * Invented fish only. No WordPress, no WooCommerce, no database: the
 * in-memory store.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/past-due-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/fake-shop-orders.php';
require_once dirname( __DIR__ ) . '/class-line-dates.php';
require_once dirname( __DIR__ ) . '/class-line-dates-shop.php';
if ( is_file( dirname( __DIR__ ) . '/class-past-due.php' ) ) {
	require_once dirname( __DIR__ ) . '/class-past-due.php';
}

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Admin_Temp;
use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Line_Dates;
use FisHotel\Misc\Sections\Clean_Room\Line_Dates_Shop;
use FisHotel\Misc\Sections\Clean_Room\Past_Due;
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
function pd_form_attribute( $name, $a, $b, $echo ) {
	$out = (string) $a === (string) $b ? ' ' . $name . '="' . $name . '"' : '';
	if ( $echo ) {
		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed attribute.
	}
	return $out;
}
if ( ! function_exists( 'selected' ) ) {
	function selected( $a, $b = true, $echo = true ) {
		return pd_form_attribute( 'selected', $a, $b, $echo );
	}
}
if ( ! function_exists( 'checked' ) ) {
	function checked( $a, $b = true, $echo = true ) {
		return pd_form_attribute( 'checked', $a, $b, $echo );
	}
}
if ( ! function_exists( 'disabled' ) ) {
	function disabled( $a, $b = true, $echo = true ) {
		return pd_form_attribute( 'disabled', $a, $b, $echo );
	}
}
if ( ! function_exists( 'wp_nonce_field' ) ) {
	function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $echo = true ) {
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( wp_create_nonce( $action ) ) . '">';
	}
}

$has = class_exists( Past_Due::class );
check( 'the Past_Due class is there (includes/sections/clean-room/class-past-due.php)', $has );
if ( ! $has ) {
	fh_finish();
}

$GLOBALS['fh_now'] = '2026-12-03 09:00:00';
$today             = '2026-12-03';

/** A group as the screens hydrate it: in a Spa tank, received 11-13-26, nothing set. */
function pd_stay( array $more = array() ) {
	return array_merge(
		array(
			'id'                   => 1,
			'species'              => 'Invented Goby',
			'size_label'           => null,
			'status'               => 'in_qt',
			'qty_live'             => 2,
			'checkin_date'         => '2026-11-13',
			'checkin_unknown'      => false,
			'cleared_date'         => null,
			'cleared_unknown'      => false,
			'sale_ready_date'      => '2026-12-20',
			'sale_ready_suggested' => '2026-12-11',
			'sale_ready'           => false,
			'ready_in_spa'         => false,
			'stand_area'           => 'spa',
			'tank_number'          => 521,
		),
		$more
	);
}

/** The cases of a group's reasons. */
function pd_cases( array $reasons ) {
	return array_column( $reasons, 'case' );
}

/* ------------------------------------------------------------------ */
echo "1. The rule (pure): what is past due, and what never is\n";

$a = Past_Due::reasons( pd_stay(), $today, '2026-11-28' );
check_same( '(a) in a Spa tank, its planned Finished QT day (11-28) has passed: finish', array( Past_Due::FINISH ), pd_cases( $a ) );
check_same( '… its words: what is late and what to do', 'Clean Room move was due 11-28-26 — still in the Spa. Move the fish to a Clean Room tank when they are ready; that records Finished QT.', $a[0]['text'] ?? '' );
check_same( '… the day it was due', '2026-11-28', $a[0]['due'] ?? '' );
check_same( '(a) on the planned day itself: not past yet', array(), Past_Due::reasons( pd_stay(), $today, '2026-12-03' ) );
check_same( '(a) a planned day still to come: nothing', array(), Past_Due::reasons( pd_stay(), $today, '2026-12-10' ) );
check_same( '(a) no planned day (a plan with no step that gives one): nothing', array(), Past_Due::reasons( pd_stay(), $today, '' ) );
check_same( '(a) a planned day before the Received day is never used (as the customer pill)', array(), Past_Due::reasons( pd_stay(), $today, '2026-11-01' ) );
check_same( '(a) the real Finished QT day recorded (status cleared): nothing', array(), Past_Due::reasons( pd_stay( array( 'status' => 'cleared', 'cleared_date' => '2026-11-29' ) ), $today, '2026-11-28' ) );

$b = Past_Due::reasons( pd_stay( array( 'sale_ready_date' => '2026-12-01', 'sale_ready' => true, 'ready_in_spa' => true ) ), $today, '2026-12-08' );
check_same( '(b) its Ready to ship day (12-01) has come while still in a Spa tank: ready in the Spa', array( Past_Due::READY_SPA ), pd_cases( $b ) );
check_same( '… its words', 'Ready to ship was due 12-01-26 — still in the Spa. Move the fish to a Clean Room tank, or change the Ready to ship day.', $b[0]['text'] ?? '' );
check_same( '(b) the same group standing in a Clean Room tank: not (b) — its Ready to ship day (12-01), earlier than the customers\' rule counts, is the owner\'s choice (a note, not a reason: bulk-ready-test.php)', array(), pd_cases( Past_Due::reasons( pd_stay( array( 'status' => 'cleared', 'cleared_date' => '2026-11-29', 'sale_ready_date' => '2026-12-01', 'sale_ready' => true, 'ready_in_spa' => false, 'stand_area' => 'clean' ) ), $today, '2026-11-28' ) ) );
$ab = Past_Due::reasons( pd_stay( array( 'sale_ready_date' => '2026-12-01', 'sale_ready' => true, 'ready_in_spa' => true ) ), $today, '2026-11-28' );
check_same( '(a) and (b) together: both said, Finished QT first', array( Past_Due::FINISH, Past_Due::READY_SPA ), pd_cases( $ab ) );

$c = Past_Due::reasons( pd_stay( array( 'status' => 'cleared', 'cleared_date' => '2026-11-20', 'stand_area' => 'clean', 'sale_ready_date' => null, 'sale_ready_suggested' => '2026-12-01' ) ), $today, '2026-11-28' );
check_same( '(c) no Ready to ship day set, the suggested day (12-01) has passed: suggested', array( Past_Due::SUGGESTED ), pd_cases( $c ) );
check_same( '… its words', 'Ready to ship was due 12-01-26 (suggested) — set the real Ready to ship day.', $c[0]['text'] ?? '' );
check_same( '(c) the suggested day is today: not past yet', array(), Past_Due::reasons( pd_stay( array( 'status' => 'cleared', 'cleared_date' => '2026-11-20', 'stand_area' => 'clean', 'sale_ready_date' => null, 'sale_ready_suggested' => '2026-12-03' ) ), $today, '2026-11-28' ) );
check_same( '(c) a set day (12-20) instead: nothing', array(), Past_Due::reasons( pd_stay( array( 'status' => 'cleared', 'cleared_date' => '2026-11-20', 'stand_area' => 'clean', 'sale_ready_suggested' => '2026-12-01' ) ), $today, '2026-11-28' ) );
check_same( '(c) a set day before the Received day counts as none (the customer pill shows the suggested day then)', array( Past_Due::SUGGESTED ), pd_cases( Past_Due::reasons( pd_stay( array( 'status' => 'cleared', 'cleared_date' => '2026-11-20', 'stand_area' => 'clean', 'sale_ready_date' => '2026-11-01', 'sale_ready_suggested' => '2026-12-01' ) ), $today, '2026-11-28' ) ) );
check_same( '(a) and (c): still in the Spa past both planned days, no set day', array( Past_Due::FINISH, Past_Due::SUGGESTED ), pd_cases( Past_Due::reasons( pd_stay( array( 'sale_ready_date' => null, 'sale_ready_suggested' => '2026-12-01' ) ), $today, '2026-11-28' ) ) );

$d = Past_Due::reasons( pd_stay( array( 'stand_area' => 'clean' ) ), $today, '2026-11-28' );
check_same( '(d) in a Clean Room tank, status still in QT (added as already here): record', array( Past_Due::RECORD ), pd_cases( $d ) );
check_same( '… its words', 'In a Clean Room tank with no Finished QT day on record. Record the Finished QT day.', $d[0]['text'] ?? '' );
check_same( '(d) finished QT on an unknown day, in a Clean Room tank: record', array( Past_Due::RECORD ), pd_cases( Past_Due::reasons( pd_stay( array( 'status' => 'cleared', 'cleared_unknown' => true, 'stand_area' => 'clean' ) ), $today, '2026-11-28' ) ) );
check_same( '(d) also once READY (the customer still sees a planned Finished QT day that has passed)', array( Past_Due::RECORD ), pd_cases( Past_Due::reasons( pd_stay( array( 'stand_area' => 'clean', 'sale_ready_date' => '2026-12-01', 'sale_ready' => true, 'ready_in_spa' => true ) ), $today, '2026-11-28' ) ) );
check_same( '(d) the day recorded: nothing', array(), Past_Due::reasons( pd_stay( array( 'status' => 'cleared', 'cleared_date' => '2026-11-20', 'stand_area' => 'clean' ) ), $today, '2026-11-28' ) );

check_same( 'never: a closed group', array(), Past_Due::reasons( pd_stay( array( 'status' => 'closed', 'qty_live' => 0 ) ), $today, '2026-11-28' ) );
check_same( 'never: a group with no fish left', array(), Past_Due::reasons( pd_stay( array( 'qty_live' => 0 ) ), $today, '2026-11-28' ) );
check_same( 'never: a group with no Received day', array(), Past_Due::reasons( pd_stay( array( 'checkin_date' => '', 'checkin_unknown' => true, 'sale_ready_date' => null, 'sale_ready_suggested' => '' ) ), $today, '2026-11-28' ) );
check_same( 'never: a group with no Received day, even in a Clean Room tank with no Finished QT day', array(), Past_Due::reasons( pd_stay( array( 'checkin_date' => '', 'checkin_unknown' => true, 'stand_area' => 'clean' ) ), $today, '' ) );
check( 'the legend says so', false !== strpos( Past_Due::words()['help'], 'no Received day' ) && false !== strpos( Past_Due::words()['help'], 'closed' ) );
check_same( 'the tag\'s word', 'action needed', Past_Due::words()['label'] );

/* ------------------------------------------------------------------ */
echo "2. The planned Clean Room day: the staff's, never in the customer's pill\n";

$store = new Fake_Store();
$store->buildings[6]['schedule'] = '14 Day CF'; // Building 600 runs another plan: its move step is day 15.
$settings  = Settings::get();
$protocols = Settings::protocols();
$ctx       = Past_Due::context( $protocols, $store->tanks(), $store->buildings() );
$t521      = $store->tank_by_number( 521 );
$t621      = $store->tank_by_number( 621 );
$probe     = array( 'checkin_date' => '2026-11-13', 'tank_id' => (int) $t521['id'] );
check_same( 'a group in 521 (the default plan, "Bath, then move to the Clean Room" on day 16): Received + 15', '2026-11-28', Past_Due::finish_planned( $ctx, $probe ) );
check_same( 'a group in 621 (building 600 runs "14 Day CF", its move step on day 15): Received + 14', '2026-11-27', Past_Due::finish_planned( $ctx, array( 'checkin_date' => '2026-11-13', 'tank_id' => (int) $t621['id'] ) ) );
check_same( '… the same day Line_Dates_Shop::plan_for() gives (one function for the staff\'s planned day)', Line_Dates_Shop::plan_for( Line_Dates_Shop::plan_ctx( $protocols, $store->tanks(), $store->buildings() ), $probe, (int) $t521['id'] ), Past_Due::finish_planned( $ctx, $probe ) );
$pill = Line_Dates::answer(
	'Invented Goby',
	Line_Dates::combine(
		array(
			Line_Dates::group(
				array( 'checkin_date' => '2026-11-13', 'status' => 'in_qt', 'qty_live' => 2, 'sale_ready_date' => '2026-12-20' ),
				array( 'today' => $today, 'finished_plan' => Line_Dates_Shop::plan_for( Line_Dates_Shop::plan_ctx( $protocols, $store->tanks(), $store->buildings() ), $probe, (int) $t521['id'] ) )
			),
		)
	)
);
check_same( '… and the customer\'s pill never carries it: its "Finished QT" is the Ready to ship day (12-20, planned)', array( false, '2026-12-20' ), array( false !== strpos( (string) json_encode( $pill ), '11-28' ), $pill['ready_planned'] ?? null ) );
$past_due_src = (string) file_get_contents( dirname( __DIR__ ) . '/class-past-due.php' );
check( 'Past_Due reads the planned day through Line_Dates_Shop::plan_for() (one function for both)', false !== strpos( $past_due_src, 'Line_Dates_Shop::plan_for(' ) );

/* ------------------------------------------------------------------ */
echo "3. Through the room: every group worked out when the screen is drawn\n";

function pd_fresh() {
	Reserve_Shop::reset();
	Reserve_Shop::flush();
	Ship_Lines::flush();
}
add_filter( 'fishotel_cleanroom_batch_present', 'pd_true' );
function pd_true() {
	return true;
}
class FST_Shipment {
	public static function get_by_order( $order_id ) {
		return array();
	}
}
/** A group received into a tank on $day, with what happened after. */
function pd_place( Fake_Store $store, $tank_number, $species, $day, array $then = array(), $qty = 2, $product = 0 ) {
	global $today, $settings;
	$tank = $store->tank_by_number( $tank_number );
	$id   = $store->create_stay( array( 'species' => $species, 'checkin_date' => $day, 'tank_id' => (int) $tank['id'], 'product_id' => $product, 'source' => $then['source'] ?? 'manual' ) );
	$store->record_event( $id, array( 'type' => 'arrival', 'qty' => $qty, 'to_tank_id' => (int) $tank['id'], 'note' => $then['arrival_note'] ?? '', 'event_at' => Front_Desk::event_at_for_date( $day, $today ) ), $today, $settings );
	if ( ! empty( $then['move'] ) ) {
		pd_move( $store, $id, $tank_number, $then['move'][0], $then['move'][1] );
	}
	if ( ! empty( $then['clear_unknown'] ) ) {
		$store->record_event( $id, array( 'type' => 'clear', 'note' => Replay::NOTE_CLEARED_UNKNOWN, 'event_at' => Front_Desk::event_at_for_date( $day, $today ) ), $today, $settings );
	}
	if ( ! empty( $then['sale'] ) ) {
		pd_sale( $store, $id, $then['sale'] );
	}
	return $id;
}
function pd_move( Fake_Store $store, $id, $from, $to, $day ) {
	global $today, $settings;
	// Noon of that site day, whatever day this test is run on (event_at_for_date() reads the real clock for "today":
	// the test's today is a fixed day, so the move would land on another day from the day after it was written).
	$store->record_event( $id, array( 'type' => 'move', 'from_tank_id' => (int) $store->tank_by_number( $from )['id'], 'to_tank_id' => (int) $store->tank_by_number( $to )['id'], 'event_at' => \FisHotel\Misc\Sections\Clean_Room\Store::site_noon_utc( $day ) ), $today, $settings );
}
function pd_sale( Fake_Store $store, $id, $day ) {
	global $today, $settings;
	$store->record_event( $id, array( 'type' => 'note', 'note' => Replay::NOTE_SALE_READY . $day, 'event_at' => gmdate( 'Y-m-d H:i:s' ) ), $today, $settings );
}
function pd_room( Fake_Store $store ) {
	global $today, $settings, $protocols;
	pd_fresh();
	$out = array();
	foreach ( $store->room( $today, $settings, $protocols )['tanks'] as $tank ) {
		foreach ( $tank['occupants'] as $stay ) {
			$out[ (int) $stay['id'] ] = $stay;
		}
	}
	return $out;
}

$ids = array(
	'a'  => pd_place( $store, 521, 'Invented Spa Goby', '2026-11-13', array( 'sale' => '2026-12-20' ) ),
	'ab' => pd_place( $store, 522, 'Invented Spa Tang', '2026-11-01', array( 'sale' => '2026-12-01' ) ),
	'c'  => pd_place( $store, 523, 'Invented Clean Wrasse', '2026-10-20', array( 'move' => array( 121, '2026-11-04' ) ) ),
	'd1' => pd_place( $store, 122, 'Invented Old Angel', '2025-06-01', array( 'source' => 'existing', 'sale' => '2025-07-01' ) ),
	'd2' => pd_place( $store, 123, 'Invented Old Basslet', '2025-05-01', array( 'source' => 'existing', 'clear_unknown' => true, 'sale' => '2025-06-01' ) ),
	'd3' => pd_place( $store, 123, 'Invented Old Hawkfish', '2025-04-01', array( 'source' => 'existing', 'clear_unknown' => true, 'sale' => '2025-06-01' ) ),
	'ok' => pd_place( $store, 621, 'Invented Fine Cardinal', '2026-11-01', array( 'move' => array( 221, '2026-11-17' ), 'sale' => '2026-12-10' ) ),
	'new' => pd_place( $store, 611, 'Invented New Blenny', '2026-12-01' ),
	'unk' => pd_place( $store, 621, 'Invented Unknown Day Puffer', '2026-11-01', array( 'arrival_note' => Replay::NOTE_ARRIVED_UNKNOWN ) ),
);
$occ = pd_room( $store );
$got = array();
foreach ( $ids as $k => $id ) {
	$got[ $k ] = pd_cases( Past_Due::of( $occ[ $id ] ?? array() ) );
}
check_same(
	'the room: (a) the goby, (a)+(b) the tang, (c) the wrasse, (d) the three old fish; the cardinal, the new blenny and the puffer with no Received day: nothing',
	array(
		'a'   => array( 'finish' ),
		'ab'  => array( 'finish', 'ready_spa' ),
		'c'   => array( 'suggested' ),
		'd1'  => array( 'record' ),
		'd2'  => array( 'record' ),
		'd3'  => array( 'record' ),
		'ok'  => array(),
		'new' => array(),
		'unk' => array(),
	),
	$got
);
check_same( 'the goby\'s Finished QT was due 11-28-26 (Received 11-13 + the default plan\'s move day)', '2026-11-28', Past_Due::of( $occ[ $ids['a'] ] )[0]['due'] ?? '' );
check_same( 'the wrasse\'s Ready to ship was due on its suggested day, 11-17-26', '2026-11-17', Past_Due::of( $occ[ $ids['c'] ] )[0]['due'] ?? '' );
check( 'Past_Due::is() for the past-due groups only', Past_Due::is( $occ[ $ids['a'] ] ) && Past_Due::is( $occ[ $ids['d1'] ] ) && ! Past_Due::is( $occ[ $ids['ok'] ] ) && ! Past_Due::is( $occ[ $ids['unk'] ] ) );
$room   = $store->room( $today, $settings, $protocols );
$totals = Admin::totals( $room['tanks'] );
check_same( 'the counters: 6 groups past due', 6, $totals['past_due'] ?? null );
check( 'no stored state: nothing in Past_Due writes an option, a transient, post meta or the database', ! preg_match( '/update_option|set_transient|update_post_meta|add_post_meta|\$wpdb|->insert\(|->update\(/', $past_due_src ) );

/* ------------------------------------------------------------------ */
echo "4. It goes away once the real day is recorded or the day is changed\n";

pd_move( $store, $ids['a'], 521, 221, $today ); // The goby moves to a Clean Room tank: Finished QT is recorded.
pd_sale( $store, $ids['c'], '2026-12-15' );     // The wrasse gets its real Ready to ship day.
$store->record_event( $ids['d1'], array( 'type' => 'clear', 'note' => Replay::NOTE_CLEARED . '2025-06-20', 'event_at' => gmdate( 'Y-m-d H:i:s' ) ), $today, $settings ); // The angel's Finished QT day recorded.
$occ = pd_room( $store );
check_same( 'the goby moved to a Clean Room tank: nothing past due (its Finished QT day is today)', array( array(), 'cleared', $today ), array( pd_cases( Past_Due::of( $occ[ $ids['a'] ] ) ), $occ[ $ids['a'] ]['status'], $occ[ $ids['a'] ]['cleared_date'] ) );
check_same( 'the wrasse with its real Ready to ship day: nothing past due', array(), pd_cases( Past_Due::of( $occ[ $ids['c'] ] ) ) );
check_same( 'the angel with its Finished QT day recorded: nothing past due', array(), pd_cases( Past_Due::of( $occ[ $ids['d1'] ] ) ) );
check_same( 'the tang, still in the Spa, still past due', array( 'finish', 'ready_spa' ), pd_cases( Past_Due::of( $occ[ $ids['ab'] ] ) ) );
check_same( 'the counters: 3 past due now', 3, Admin::totals( $store->room( $today, $settings, $protocols )['tanks'] )['past_due'] ?? null );
// Put the goby and the wrasse back as they were for the screens below: a new goby and a new wrasse.
$ids['a'] = pd_place( $store, 521, 'Invented Spa Goby', '2026-11-13', array( 'sale' => '2026-12-20' ) );
$ids['c'] = pd_place( $store, 523, 'Invented Clean Wrasse', '2026-10-20', array( 'move' => array( 121, '2026-11-04' ) ) );
$occ      = pd_room( $store );

/* ------------------------------------------------------------------ */
echo "5. The Fish groups tab: its rows and its filter\n";

check_same( 'the request ?past_due=1 asks for every past-due group, ?past_due=record for the "record the day" ones', array( 'all', 'record', '' ), array( Admin::filters_from_request( array( 'past_due' => '1' ) )['past_due'] ?? null, Admin::filters_from_request( array( 'past_due' => 'record' ) )['past_due'] ?? null, Admin::filters_from_request( array() )['past_due'] ?? null ) );
$rows = Admin::stays_tab_rows( $store, Admin::filters_from_request( array( 'past_due' => '1' ) ), $today, $settings );
$want = array( $ids['ab'], $ids['d2'], $ids['d3'], $ids['a'], $ids['c'] );
sort( $want );
$have = array_map( 'intval', array_column( $rows, 'id' ) );
sort( $have );
check_same( '"Past due" lists the five past-due groups (the tang, the goby, the wrasse, the basslet, the hawkfish)', $want, $have );
$rec = array_map( 'intval', array_column( Admin::stays_tab_rows( $store, Admin::filters_from_request( array( 'past_due' => 'record' ) ), $today, $settings ), 'id' ) );
sort( $rec );
check_same( '"record the day": only the two old fish without a Finished QT day', array( $ids['d2'], $ids['d3'] ), $rec );

$filters        = Admin::filters_from_request( array() );
$stays          = Admin::stays_tab_rows( $store, $filters, $today, $settings );
$tab            = 'stays';
$can_settings   = false;
$tables_ok      = true;
$show_closed    = false;
$closed_stays   = array();
$csv_url        = 'https://example.test/csv';
$xlsx_url       = 'https://example.test/xlsx';
$flash          = '';
$sizes          = array();
$fish_tanks     = array();
$picks          = array( 'suppliers' => array(), 'origins' => array() );
$product_states = array();
$stock_notes    = array();
ob_start();
include FISHOTEL_MISC_PATH . 'includes/sections/clean-room/views/stays.php';
$stays_html = (string) ob_get_clean();
$row_of     = static function ( $id ) use ( $stays_html ) {
	$from = strpos( $stays_html, 'id="fh-cr-stay-' . (int) $id . '"' );
	if ( false === $from ) {
		return '';
	}
	$start = strrpos( substr( $stays_html, 0, $from ), '<tr' );
	return substr( $stays_html, $start, strpos( $stays_html, '</tr>', $from ) - $start );
};
check( 'the goby\'s row: marked past due, the ACTION NEEDED tag and what to do', 1 === preg_match( '/^<tr[^>]*class="[^"]*is-pastdue/', $row_of( $ids['a'] ) ) && false !== strpos( $row_of( $ids['a'] ), 'class="fh-cr-action"' ) && false !== strpos( $row_of( $ids['a'] ), 'Clean Room move was due 11-28-26 — still in the Spa. Move the fish to a Clean Room tank when they are ready; that records Finished QT.' ) );
check( 'the tang\'s row: both days, and the red line replaces the old "Ready to ship day passed, still in the Spa" warning', false !== strpos( $row_of( $ids['ab'] ), 'Ready to ship was due 12-01-26 — still in the Spa.' ) && false === strpos( $row_of( $ids['ab'] ), '>Ready to ship day passed, still in the Spa<' ) );
check( 'staff still read the real Clean Room day: the cardinal\'s row shows Finished QT 11-17-26', 1 === preg_match( '/<td class="fh-cr-date">11-17-26<\/td>/', $row_of( $ids['ok'] ) ), $row_of( $ids['ok'] ) );
check( 'the cardinal\'s row: not marked', '' !== $row_of( $ids['ok'] ) && false === strpos( $row_of( $ids['ok'] ), 'is-pastdue' ) && false === strpos( $row_of( $ids['ok'] ), 'fh-cr-action' ) );
check( 'the filter: a "Past due (action needed)" tick', 1 === preg_match( '/<input type="checkbox" name="past_due" value="1"[^>]*>\s*<span>Past due \(action needed\)<\/span>/', $stays_html ) );

/* ------------------------------------------------------------------ */
echo "6. The Systems board: the cards, the counter, the legend\n";

pd_fresh();
$room       = $store->room( $today, $settings, $protocols );
$tanks      = $room['tanks'];
$todo       = $room['todo'];
$filters    = Admin::filters_from_request( array() );
$labels_url = 'https://example.test/labels';
$groups     = \FisHotel\Misc\Sections\Clean_Room\Layout::group( $store->buildings(), $tanks );
$totals     = Admin::totals( $tanks );
$doses      = \FisHotel\Misc\Sections\Clean_Room\Dose::board_doses( $store->latest_doses() );
$sizes      = \FisHotel\Misc\Sections\Clean_Room\Sizes::standard( $store, $settings )['sizes'];
$temp       = Admin_Temp::board( $store, $tanks, $protocols, $today );
$origins    = Admin::origins( $store, $tanks );
$tab        = 'board';
ob_start();
include FISHOTEL_MISC_PATH . 'includes/sections/clean-room/views/board.php';
$board = (string) ob_get_clean();
$card_of = static function ( $number ) use ( $board ) {
	$at = strpos( $board, '<span class="fh-cr-tank__number">' . (int) $number . '</span>' );
	if ( false === $at ) {
		return '';
	}
	$head  = strrpos( substr( $board, 0, $at ), '<div class="fh-cr-tank__head">' );
	$start = strrpos( substr( $board, 0, (int) $head ), '<div class="fh-cr-tank' );
	$end   = strpos( $board, 'fh-cr-tank__link', $at );
	return substr( $board, $start, $end - $start );
};
check( 'the counter: a red "5 past due" that opens the Fish groups tab filtered to them', 1 === preg_match( '/<a class="fh-cr-chip fh-cr-chip--pastdue" href="[^"]*tab=stays[^"]*past_due=1"[^>]*><strong>5<\/strong> past due<\/a>/', $board ) );
check( 'the old amber "past their Ready to ship day, still in the Spa" counter is gone (now past due, the same red)', false === strpos( $board, 'past their Ready to ship day, still in the Spa' ) );
check( 'tank 521 (the goby): the card marked past due', 1 === preg_match( '/^<div class="fh-cr-tank[^"]*is-pastdue/', $card_of( 521 ) ) );
check( '… the ACTION NEEDED tag beside the IN QT badge, in the badge\'s own cell', 1 === preg_match( '/<span class="fh-cr-cardline__state">\s*<span[^>]*fh-cr-badge--in_qt[^>]*>in QT<\/span>.*?<span class="fh-cr-action"[^>]*>action needed<\/span>.*?<\/span>\s*<span class="fh-cr-cardline__notes">/s', $card_of( 521 ) ) );
check( '… and under the line, what is late (short), what to do on hover or a tap', 1 === preg_match( '/<span class="fh-cr-short fh-cr-pastdue"><button type="button" class="fh-cr-short__head" title="Clean Room move was due 11-28-26 — still in the Spa\. Move the fish to a Clean Room tank when they are ready; that records Finished QT\."[^>]*>Clean Room move was due 11-28-26 — still in the Spa<\/button><span class="fh-cr-short__more" id="[^"]+" hidden>Move the fish to a Clean Room tank when they are ready; that records Finished QT\.<\/span><\/span>/', $card_of( 521 ) ) );
check( 'tank 522 (the tang): no amber "ready date passed" beside the red line', false !== strpos( $card_of( 522 ), 'Ready to ship was due 12-01-26 — still in the Spa.' ) && false === strpos( $card_of( 522 ), 'Ready to ship day passed, still in the Spa' ) );
check( 'tank 123 (the two old fish): marked, "Record the Finished QT day"', 1 === preg_match( '/^<div class="fh-cr-tank[^"]*is-pastdue/', $card_of( 123 ) ) && false !== strpos( $card_of( 123 ), 'Record the Finished QT day.' ) );
check( 'tank 221 (the cardinal) and 611 (the new blenny): not marked', '' !== $card_of( 221 ) && false === strpos( $card_of( 221 ), 'is-pastdue' ) && false === strpos( $card_of( 221 ), 'fh-cr-action' ) && false === strpos( $card_of( 611 ), 'is-pastdue' ) );
check( 'tank 621 (the puffer, no Received day): not marked', false === strpos( $card_of( 621 ), 'is-pastdue' ) );
check( 'the legend: ACTION NEEDED and what it means', 1 === preg_match( '/<li><span class="fh-cr-action">action needed<\/span> [^<]*has passed[^<]*<\/li>/', $board ) );

/* ------------------------------------------------------------------ */
echo "7. Systems' To do tab\n";

pd_fresh();
$room  = $store->room( $today, $settings, $protocols );
$list  = Front_Desk::todo_screen( $room['todo'] );
$past_due = Past_Due::todo_list( $room['tanks'] );
$tab   = Admin_Temp::TAB;
$flash = '';
ob_start();
include FISHOTEL_MISC_PATH . 'includes/sections/clean-room/views/todo.php';
$todo_html = (string) ob_get_clean();
check( 'an "Action needed" block with the tang and the goby (behind building 500\'s one line, 0.46.45), each linked to its group', 1 === preg_match( '/<section class="fh-cr-pastdue-list"/', $todo_html ) && 1 === preg_match( '/<a href="[^"]*tab=stays[^"]*tank=522[^"]*#fh-cr-stay-' . $ids['ab'] . '"/', $todo_html ) && 1 === preg_match( '/<a href="[^"]*tank=521[^"]*#fh-cr-stay-' . $ids['a'] . '"/', $todo_html ) );
check( '… the wrasse (no Ready to ship day, on no invoice and no order) in ONE line with a count, to the filtered list', 1 === preg_match( '/<a href="[^"]*past_due=suggested"><strong>1 fish group has no Ready to ship day, and its suggested day has passed<\/strong>/', $todo_html ) && false === strpos( $todo_html, '#fh-cr-stay-' . $ids['c'] . '"' ) );
check( '… and ONE line for the old fish with no Finished QT day: "2 fish groups"', 1 === preg_match( '/2 fish groups in Clean Room tanks have no Finished QT day recorded/', $todo_html ) && 1 === preg_match( '/past_due=record/', $todo_html ) );

/* ------------------------------------------------------------------ */
echo "8. The phone's tank screen\n";

pd_fresh();
$screen = Front_Desk::screen_from( $store, 521, $settings, $today );
$goby   = null;
foreach ( $screen['tank']['occupants'] as $o ) {
	if ( (int) $o['stayId'] === (int) $ids['a'] ) {
		$goby = $o;
	}
}
check_same( 'the goby on the phone: the tag and what to do', array( 'action needed', array( 'Clean Room move was due 11-28-26 — still in the Spa. Move the fish to a Clean Room tank when they are ready; that records Finished QT.' ), array( 'finish' ) ), array( $goby['actionLabel'] ?? null, $goby['pastDue'] ?? null, $goby['pastDueCases'] ?? null ) );
pd_fresh();
$screen = Front_Desk::screen_from( $store, 221, $settings, $today );
check_same( 'the cardinal on the phone: nothing', array( array() ), array_values( array_unique( array_map( static function ( $o ) { return $o['pastDue'] ?? null; }, $screen['tank']['occupants'] ), SORT_REGULAR ) ) );
$fd_js = (string) file_get_contents( dirname( __DIR__ ) . '/js/front-desk.js' );
check( 'the phone draws the tag beside the badge and the red lines', false !== strpos( $fd_js, "'fh-fd-action'" ) && false !== strpos( $fd_js, "'fh-fd-pastdue'" ) );

/* ------------------------------------------------------------------ */
echo "9. The product screen's Systems box\n";

$pid = 9701;
new Fh_Shop_Product( $pid, 'Invented Spa Goby', array( 'quarantined-fish' ) );
$store->update_stay_fields( $ids['a'], array( 'product_id' => $pid ) );
pd_fresh();
$stays        = Admin::product_stays( $store, $pid, $today, $settings );
$facts        = $store->product_facts( $pid, $today, $settings );
$board_url    = 'https://example.test/stays';
$stock_notes  = array();
$release_ts   = 0;
$release_url  = '';
$product_id   = $pid;
$nonce_action = 'fh-test-' . $pid;
$fish_page    = '';
ob_start();
include FISHOTEL_MISC_PATH . 'includes/sections/clean-room/views/meta-box.php';
$box = (string) ob_get_clean();
check( 'the box: the ACTION NEEDED tag and the sentence beside the group', false !== strpos( $box, 'class="fh-cr-action"' ) && false !== strpos( $box, 'Clean Room move was due 11-28-26 — still in the Spa. Move the fish to a Clean Room tank when they are ready; that records Finished QT.' ) );

/* ------------------------------------------------------------------ */
echo "10. The Today page (under Fish room)\n";

pd_fresh();
$room  = $store->room( $today, $settings, $protocols );
$lines = Past_Due::today_lines( $room['tanks'] );
$keys  = array_column( $lines, 'key' );
$b500  = (int) $store->tank_by_number( 521 )['building_id'];
check_same( 'the tang and the goby, both late out of building 500: ONE line for the building (0.46.45); the tang\'s Ready to ship day its own; the wrasse (no Ready to ship day, on no invoice) and the old fish as ONE line each', array( 'clean-room-pastdue-b' . $b500 . '-finish', 'clean-room-pastdue-' . $ids['ab'], 'clean-room-pastdue-suggested', 'clean-room-pastdue-record' ), $keys );
check_same( 'the building\'s line', array( 'fish-room', 'bad', 'Building 500 is due to be moved to the Clean Room (since 11-16-26)', '2 fish groups in 2 tanks are still in the Spa. Moving them to Clean Room tanks records Finished QT.', 2 ), array( $lines[0]['group'] ?? '', $lines[0]['tone'] ?? '', $lines[0]['text'] ?? '', $lines[0]['detail'] ?? '', $lines[0]['count'] ?? 0 ) );
$tang = $lines[1];
check_same( 'the tang\'s line: under Fish room, red, its words', array( 'fish-room', 'bad', 'Action needed: Invented Spa Tang, tank 522: Ready to ship was due 12-01-26 — still in the Spa' ), array( $tang['group'] ?? '', $tang['tone'] ?? '', $tang['text'] ?? '' ) );
check( '… what to do in its detail, and a link straight to the group', 0 === strpos( (string) ( $tang['detail'] ?? '' ), 'Move the fish to a Clean Room tank, or change the Ready to ship day.' ) && 1 === preg_match( '/tab=stays.*tank=522.*#fh-cr-stay-' . $ids['ab'] . '$/', (string) ( $tang['url'] ?? '' ) ) );
check( 'every line fits the Today page (160 characters)', max( array_map( static function ( $l ) { return max( strlen( $l['text'] ), strlen( $l['detail'] ) ); }, $lines ) ) <= 160 );
$rec_line = end( $lines );
check_same( 'the old fish: ONE line with a count, to the filtered list', array( 'Action needed: 2 fish groups in Clean Room tanks have no Finished QT day recorded', 2 ), array( $rec_line['text'] ?? '', $rec_line['count'] ?? 0 ) );
check( '… linked to the Fish groups tab\'s "record the day" filter', 1 === preg_match( '/tab=stays.*past_due=record/', (string) ( $rec_line['url'] ?? '' ) ) );
$many = array();
for ( $i = 1; $i <= 14; $i++ ) {
	$many[] = array( 'number' => 500 + $i, 'occupants' => array( pd_stay( array( 'id' => 500 + $i, 'tank_number' => 500 + $i, 'past_due' => Past_Due::reasons( pd_stay(), $today, '2026-11-28' ) ) ) ) ); // Each in its own water: nothing to gather.
}
$cut = Past_Due::today_lines( $many );
check_same( 'fourteen groups past due, each in its own water: eight lines, then "6 more" to the filtered list', array( 9, 'clean-room-pastdue-more', 'Action needed: 6 more fish groups past due' ), array( count( $cut ), end( $cut )['key'] ?? '', end( $cut )['text'] ?? '' ) );
$with = Past_Due::with_today_lines( array( array( 'key' => 'clean-room-todo', 'text' => 'Tanks: 3 things to do' ), array( 'key' => 'clean-room-pastdue-7', 'text' => 'old' ) ), $lines );
check( 'with_today_lines(): the old past-due lines replaced, never doubled; the To do line kept first', 'clean-room-todo' === $with[0]['key'] && count( $with ) === 1 + count( $lines ) && ! in_array( 'old', array_column( $with, 'text' ), true ) );
$cr_src = (string) file_get_contents( dirname( __DIR__ ) . '/class-clean-room.php' );
check( 'the Today filter adds them (Clean_Room::filter_today_lines() → Past_Due::today_lines())', 1 === preg_match( '/function filter_today_lines.*?Past_Due::today_lines\(/s', $cr_src ) );
require_once FISHOTEL_MISC_PATH . 'includes/sections/today/class-model.php';
check( 'the Today page keeps room for them: up to 24 lines', 24 === \FisHotel\Misc\Sections\Today\Model::EXTRA_LINES_MAX );

/* ------------------------------------------------------------------ */
echo "11. Customers: their pills are not touched\n";

check_same( 'the invoice line answer\'s keys: six, none for the Clean Room day', array( 'name', 'state', 'checked_in', 'ready', 'ready_planned', 'origin' ), Line_Dates::ANSWER_KEYS );
$ld = (string) file_get_contents( dirname( __DIR__ ) . '/class-line-dates.php' ) . (string) file_get_contents( dirname( __DIR__ ) . '/class-line-dates-shop.php' ) . (string) file_get_contents( dirname( __DIR__ ) . '/class-public-facts.php' );
check( 'nothing a customer reads knows of Past_Due or "action needed"', false === stripos( $ld, 'Past_Due' ) && false === stripos( $ld, 'action needed' ) && false === stripos( $ld, 'past due' ) );
check_same( 'a past-due line\'s pill answer: its six keys, the Ready to ship day still planned, nothing of the Clean Room move that is late', array( Line_Dates::ANSWER_KEYS, null, '2026-12-20', false ), array( array_keys( $pill ), array_key_exists( 'ready', $pill ) ? $pill['ready'] : 'missing', $pill['ready_planned'] ?? null, (bool) preg_match( '/finish|11-28/', (string) json_encode( $pill ) ) ) );

/* ------------------------------------------------------------------ */
echo "12. The look: dark red, calm, readable on the dark Systems page and the light product screen\n";

$css = (string) file_get_contents( dirname( __DIR__ ) . '/css/clean-room-admin.css' );
/** WCAG contrast of two #rrggbb colours. */
function pd_contrast( $a, $b ) {
	$l = static function ( $hex ) {
		$hex = ltrim( $hex, '#' );
		$out = array();
		foreach ( array( 0, 2, 4 ) as $i ) {
			$c     = hexdec( substr( $hex, $i, 2 ) ) / 255;
			$out[] = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
		}
		return 0.2126 * $out[0] + 0.7152 * $out[1] + 0.0722 * $out[2];
	};
	$x = $l( $a );
	$y = $l( $b );
	return ( max( $x, $y ) + 0.05 ) / ( min( $x, $y ) + 0.05 );
}
$rule = static function ( $selector ) use ( $css ) {
	return preg_match( '/(?:^|\}|\*\/)\s*' . preg_quote( $selector, '/' ) . '\s*\{([^}]*)\}/', $css, $m ) ? $m[1] : '';
};
$color = static function ( $body, $prop ) {
	return preg_match( '/(?:^|;|\s)' . preg_quote( $prop, '/' ) . ':\s*(#[0-9a-fA-F]{6})/', $body, $m ) ? strtolower( $m[1] ) : '';
};
$tag = $rule( '.fh-cr-action' );
check( 'the tag: white on dark red, at least 4.5:1', '' !== $color( $tag, 'color' ) && '' !== $color( $tag, 'background' ) && pd_contrast( $color( $tag, 'color' ), $color( $tag, 'background' ) ) >= 4.5 );
$line = $rule( '.fh-cr-pastdue' );
check( 'the red line on the dark Systems page (#1a1a1a): at least 4.5:1', '' !== $color( $line, 'color' ) && pd_contrast( $color( $line, 'color' ), '#1a1a1a' ) >= 4.5 && pd_contrast( $color( $line, 'color' ), '#2a1b1b' ) >= 4.5 );
$light = $rule( '.fh-cr-metabox .fh-cr-pastdue' );
check( 'the red line on the light product screen (white): at least 4.5:1', '' !== $color( $light, 'color' ) && pd_contrast( $color( $light, 'color' ), '#ffffff' ) >= 4.5 );
$dark_box = $rule( 'body.fh-dark-admin .fh-cr-metabox .fh-cr-pastdue' );
check( '… and on the product screen in the dark admin look', '' !== $color( $dark_box, 'color' ) && pd_contrast( $color( $dark_box, 'color' ), '#1a1a1a' ) >= 4.5 );
check( 'the card: a dark red border and a light red tint', 1 === preg_match( '/\.fh-cr-tank\.is-pastdue\s*\{[^}]*border-color:[^}]*background:/', $css ) );
check( 'the counter: red', 1 === preg_match( '/\.fh-cr-chip--pastdue\s*\{[^}]*border-left-color:/', $css ) );
$fd_css = (string) file_get_contents( dirname( __DIR__ ) . '/css/front-desk.css' );
check( 'the phone: the tag and the marked row', 1 === preg_match( '/\.fh-fd-action\s*\{/', $fd_css ) && 1 === preg_match( '/\.fh-fd-occ\.is-pastdue\s*\{/', $fd_css ) );

/* ------------------------------------------------------------------ */
echo "13. Review fixes: the day customers read, never a second meaning, nothing hidden\n";

// Customers read the Ready to ship day under the word "Finished QT" (theme two days); the planned move to the
// Clean Room is a staff day only, so (a) never uses the customers' word and never tells anyone to type a day.
$a13 = Past_Due::reasons( pd_stay(), $today, '2026-11-28' );
check( '(a) says what it is — the planned move to the Clean Room — and never "record the real Finished QT day"', false !== strpos( $a13[0]['text'] ?? '', 'Clean Room move was due 11-28-26' ) && false === stripos( $a13[0]['text'] ?? '', 'record the real' ) && false === strpos( $a13[0]['head'] ?? '', 'Finished QT was due' ) );
check_same( 'P7: (a) never for a group no longer in QT (finished QT, standing in a Spa tank)', array(), pd_cases( Past_Due::reasons( pd_stay( array( 'status' => 'cleared', 'cleared_date' => '2026-11-20' ) ), $today, '2026-11-28' ) ) );
check_same( 'P7: … nor for one finished QT on a day not known, standing in a Spa tank', array(), pd_cases( Past_Due::reasons( pd_stay( array( 'status' => 'cleared', 'cleared_date' => null, 'cleared_unknown' => true ) ), $today, '2026-11-28' ) ) );

$r1 = Past_Due::reasons( pd_stay( array( 'checkin_date' => '2026-09-20', 'status' => 'cleared', 'cleared_date' => '2026-10-17', 'sale_ready_date' => '2026-10-29', 'sale_ready' => true, 'ready_in_spa' => false, 'stand_area' => 'spa' ) ), $today, '2026-10-05' );
check_same( '(b) a finished group moved back into a Spa tank, its Ready to ship day passed: ready in the Spa (customers read that day as planned)', array( Past_Due::READY_SPA ), pd_cases( $r1 ) );
check_same( '… its words', 'Ready to ship was due 10-29-26 — still in the Spa. Move the fish to a Clean Room tank, or change the Ready to ship day.', $r1[0]['text'] ?? '' );
$id24 = Past_Due::reasons( pd_stay( array( 'status' => 'cleared', 'cleared_date' => '2026-11-25', 'sale_ready_date' => '2026-12-01', 'sale_ready' => true, 'ready_in_spa' => false, 'stand_area' => 'spa' ) ), $today, '2026-11-28' );
check_same( '(b) a Finished QT day typed for a group that stayed in the Spa: its Ready to ship day passing is still flagged', array( Past_Due::READY_SPA ), pd_cases( $id24 ) );
check_same( '(b) a set day before the Received day counts as none (the customer reads the suggested day): not (b)', array(), pd_cases( Past_Due::reasons( pd_stay( array( 'sale_ready_date' => '2026-11-01', 'sale_ready' => true, 'ready_in_spa' => true ) ), $today, '2026-12-08' ) ) );

$s1 = Past_Due::reasons( pd_stay( array( 'status' => 'cleared', 'cleared_date' => '2026-11-20', 'stand_area' => 'clean', 'sale_ready_date' => '2026-11-30', 'sale_ready' => true ) ), $today, '2026-11-28' );
check_same( 'early (0.46.32): in a Clean Room tank, its Ready to ship day (11-30) passed under 28 days after Received — the owner\'s choice, no reason', array(), pd_cases( $s1 ) );
check_same( '… a grey note instead, with nothing to do', 'Ready to ship 11-30-26 is earlier than 28 days after Received (your choice)', Past_Due::notes( pd_stay( array( 'status' => 'cleared', 'cleared_date' => '2026-11-20', 'stand_area' => 'clean', 'sale_ready_date' => '2026-11-30', 'sale_ready' => true ) ), $today )[0]['text'] ?? '' );
check_same( 'early: on that day itself, nothing is late yet', array(), pd_cases( Past_Due::reasons( pd_stay( array( 'status' => 'cleared', 'cleared_date' => '2026-11-20', 'stand_area' => 'clean', 'sale_ready_date' => '2026-12-03', 'sale_ready' => true ) ), $today, '2026-11-28' ) ) );
$before = Past_Due::reasons( pd_stay( array( 'checkin_date' => '2026-10-01', 'status' => 'cleared', 'cleared_date' => '2026-11-25', 'stand_area' => 'clean', 'sale_ready_date' => '2026-11-20', 'sale_ready' => true ) ), $today, '2026-10-16' );
check_same( 'early: a Ready to ship day before the Finished QT day — no reason either; the note says so', array( array(), 'Ready to ship 11-20-26 is before its Finished QT day 11-25-26 (your choice)' ), array( $before, Past_Due::notes( pd_stay( array( 'checkin_date' => '2026-10-01', 'status' => 'cleared', 'cleared_date' => '2026-11-25', 'stand_area' => 'clean', 'sale_ready_date' => '2026-11-20', 'sale_ready' => true ) ), $today )[0]['text'] ?? '' ) );
check_same( 'a Ready to ship day the customers count (28 days after Received, after Finished QT): nothing', array(), Past_Due::reasons( pd_stay( array( 'checkin_date' => '2026-10-01', 'status' => 'cleared', 'cleared_date' => '2026-10-20', 'stand_area' => 'clean', 'sale_ready_date' => '2026-11-01', 'sale_ready' => true ) ), $today, '2026-10-16' ) );
check_same( 'early follows the shop\'s own days setting (fishotel_cleanroom_public_facts_days)', array(), pd_cases( Past_Due::reasons( pd_stay( array( 'status' => 'cleared', 'cleared_date' => '2026-11-20', 'stand_area' => 'clean', 'sale_ready_date' => '2026-11-30', 'sale_ready' => true ) ), $today, '2026-11-28', null, 14 ) ) );

$spa_ready = pd_stay( array( 'status' => 'cleared', 'cleared_date' => '2026-11-25', 'sale_ready_date' => '2026-12-01', 'sale_ready' => true, 'stand_area' => 'spa' ) );
check_same( 'the badge: a group standing in a Spa tank reads IN QT, whatever its status (never READY in the Spa)', array( 'in_qt', 'in_qt', 'ready' ), array( Reserve::state( $spa_ready )['shown'], Reserve::state( array_merge( $spa_ready, array( 'on_invoice' => 2 ) ) )['shown'], Reserve::state( array_merge( $spa_ready, array( 'stand_area' => 'clean' ) ) )['shown'] ) );

$sold_clean = pd_stay( array( 'stand_area' => 'clean', 'status' => 'in_qt', 'qty_live' => 2, 'reserved' => 2 ) );
check_same( 'the badge: a Clean Room group with no Finished QT day whose fish are all sold reads RESERVED (still "day not recorded")', array( 'reserved', true ), array( Reserve::state( $sold_clean )['shown'], Reserve::state( $sold_clean )['unrecorded'] ) );

// Old fish with no Ready to ship day never flood the lists: (c) gets its own line only for fish on an invoice or an order.
$c_stay = static function ( $id, array $more = array() ) use ( $today ) {
	$stay = pd_stay( array_merge( array( 'id' => $id, 'species' => 'Invented Old ' . $id, 'status' => 'cleared', 'cleared_date' => '2025-05-20', 'checkin_date' => '2025-05-01', 'sale_ready_date' => null, 'sale_ready_suggested' => '2025-05-29', 'stand_area' => 'clean', 'tank_number' => 212 ), $more ) );
	$stay['past_due'] = Past_Due::reasons( $stay, $today, '2025-05-16' );
	return $stay;
};
$spa_a          = pd_stay( array( 'id' => 905, 'species' => 'Invented Late Goby' ) );
$spa_a['past_due'] = Past_Due::reasons( $spa_a, $today, '2026-11-28' );
$tanks13 = array(
	array( 'number' => 212, 'status' => 'active', 'occupants' => array( $c_stay( 901 ), $c_stay( 902 ), $c_stay( 903, array( 'on_invoice' => 1 ) ), $c_stay( 904, array( 'reserved' => 1 ) ) ) ),
	array( 'number' => 521, 'status' => 'active', 'occupants' => array( $spa_a ) ),
);
$list13 = Past_Due::todo_list( $tanks13 );
check_same( 'todo_list: own entries only for the fish on an invoice or an order, and the Spa group; the two free old groups as ONE count', array( array( 903, 904, 905 ), 2 ), array( array_column( $list13['groups'], 'id' ), $list13['suggested'] ?? null ) );
$l13 = Past_Due::today_lines( $tanks13 );
check_same( 'Today: the two promised groups of tank 212 as one line (0.46.45), the Spa group, then ONE line for the old fish with no Ready to ship day', array( 'clean-room-pastdue-t212-suggested', 'clean-room-pastdue-905', 'clean-room-pastdue-suggested' ), array_column( $l13, 'key' ) );
$sug = end( $l13 );
check_same( '… its words and count, linked to the Fish groups tab filtered to them', array( 'Action needed: 2 fish groups have no Ready to ship day, and their suggested day has passed', 2, 'bad', 'fish-room' ), array( $sug['text'] ?? '', $sug['count'] ?? 0, $sug['tone'] ?? '', $sug['group'] ?? '' ) );
check( '… ?past_due=suggested', 1 === preg_match( '/tab=stays.*past_due=suggested/', (string) ( $sug['url'] ?? '' ) ) && 'suggested' === ( Admin::filters_from_request( array( 'past_due' => 'suggested' ) )['past_due'] ?? '' ) );
check_same( 'the Fish groups filter ?past_due=suggested: only the groups with no Ready to ship day past their suggested day', array( 901, 902, 903, 904 ), array_map( 'intval', array_column( Admin::narrow_stays( $tanks13[0]['occupants'] + array( 9 => $spa_a ), array( 'past_due' => 'suggested' ) ), 'id' ) ) );

// The counter counts what the lists count: a past-due group in an offline tank too.
$off = $tanks13;
$off[1]['status'] = 'offline';
check_same( 'the counter: a past-due group in an offline tank is counted (the list it opens has it)', 5, Admin::totals( $off )['past_due'] );

// where_of(): the room's own word wins; a temporary tank is what it is set up as.
$ctx13 = array( 'tanks' => array( 70 => array( 'id' => 70, 'effective_area' => 'spa', 'building' => array( 'area' => 'spa' ) ), 71 => array( 'id' => 71, 'own_water' => true, 'building' => array( 'area' => 'temp' ), 'setup' => array( 'kind' => 'clean' ) ) ) );
check_same( 'P16: where_of() keeps the room\'s own stand_area', 'clean', Past_Due::where_of( $ctx13, array( 'tank_id' => 70, 'stand_area' => 'clean' ) ) );
check_same( 'P17: where_of() reads a temporary tank as what it is set up as (clean), not its building', 'clean', Past_Due::where_of( $ctx13, array( 'tank_id' => 71 ) ) );
check_same( '… and a tank of a Spa building as the Spa', 'spa', Past_Due::where_of( $ctx13, array( 'tank_id' => 70 ) ) );

// One Board line, two groups with the same sentence: said once.
check_same( 'P20: of_line(): the same sentence once', 1, count( Past_Due::of_line( array( $spa_a, array_merge( $spa_a, array( 'id' => 906 ) ) ) ) ) );
$long = Past_Due::name( array( 'species' => str_repeat( 'Invented Longname ', 6 ), 'size_label' => 'M' ) );
check( 'P33: a long name is cut (47 letters and …), its size kept', 1 === preg_match( '/^.{47}… M$/u', $long ), $long );

// Through the room: each building's own plan (S2).
$s2 = pd_place( $store, 621, 'Invented Plan Tang', '2026-11-13' );
$occ = pd_room( $store );
check_same( 'S2: the room works out the planned day with the buildings — a group in 621 (building 600, "14 Day CF"): Received + 14', array( '2026-11-27', '2026-11-27' ), array( $occ[ $s2 ]['finish_planned'] ?? '', Past_Due::of( $occ[ $s2 ] )[0]['due'] ?? '' ) );

// The phone: both the tank screen's rows and the group's own screen draw the tag and the red lines (J3).
check( 'J3: the occupant row and the group\'s screen both add actionNodes(o) next to the badge — the whole sentence on both', 2 <= preg_match_all( '/\]\.concat\(actionNodes\(o\), \[/', $fd_js ) && 1 === preg_match( '/function occupantNode\(.*?\]\.concat\(actionNodes\(o\)/s', $fd_js ) );

// The legend says which day customers read as "Finished QT".
check( 'the legend: customers\' invoices call the Ready to ship day "Finished QT"', false !== strpos( Past_Due::words()['help'], 'customers\' invoices call "Finished QT"' ) );

// The merged Settings words and the version (G1–G3).
$settings_view = (string) file_get_contents( dirname( __DIR__ ) . '/views/settings.php' );
check( 'G1: the dates switch says customers see two days, that "Finished QT" is the Ready to ship day, and that the Clean Room day stays on staff screens', false !== strpos( $settings_view, 'customers see two days' ) && false !== strpos( $settings_view, '"Finished QT" is the Ready to ship day' ) && false !== strpos( $settings_view, 'each fish line of a customer\\\'s invoice on the website' ) && false !== strpos( $settings_view, 'that day stays on these staff screens' ) && false === strpos( $settings_view, 'Received, Finished QT and Ready to ship days' ) );
check( 'G2: the origin text in Systems words', false !== strpos( $settings_view, 'the fish order its fish group came from (Systems → Fish orders)' ) && false === strpos( $settings_view, 'tank group was checked in' ) );
$main = (string) file_get_contents( FISHOTEL_MISC_PATH . 'fishotel-misc-plugin.php' );
check( 'G3: the version constant is the plugin header\'s version', 1 === preg_match( '/^\s*\*\s*Version:\s*([0-9.]+)/m', $main, $vh ) && 1 === preg_match( "/define\\( 'FISHOTEL_MISC_VERSION', '([0-9.]+)' \\);/", $main, $vc ) && $vh[1] === $vc[1] );

// The dark admin look: the counter stays red, the Today lines keep their own colour (never link blue).
$chip_dark = $rule( 'body.fh-dark-admin a.fh-cr-chip--pastdue' );
check( 'the counter in the dark admin look: the same red text as everywhere (never link blue), at least 7:1 on its tint', '' !== $color( $chip_dark, 'color' ) && $color( $chip_dark, 'color' ) === $color( $rule( '.fh-cr-chip--pastdue' ), 'color' ) && pd_contrast( $color( $chip_dark, 'color' ), '#2a1b1b' ) >= 7 );
$today_css = (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/today/css/today-admin.css' );
check( 'the Today lines in the dark admin look: their own colour, not link blue', 1 === preg_match( '/body\.fh-dark-admin \.fh-today-line > a\s*\{[^}]*color:\s*inherit/', $today_css ) );

fh_finish();
