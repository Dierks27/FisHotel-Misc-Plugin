<?php
/**
 * A Ready to ship day earlier than the customers' 28 days is the owner's
 * choice, and the Fish groups tab's bulk edit of the Ready to ship day.
 *
 *  1. The early case (Past_Due::EARLY) is never "action needed": not a
 *     reason, not on the Today page, not in "N more", not on the board,
 *     the Fish groups rows, the phone or the counters — a grey note on the
 *     group instead (Past_Due::notes()), with no instruction. Every other
 *     case stays exactly as it was.
 *  2. What customers are shown does not change (Line_Dates::group(),
 *     Public_Facts::judge() pinned for an early group, before and after).
 *  3. Bulk edit (Admin::stays_ready(), AJAX fishotel_cleanroom_stays_ready):
 *     each ticked group gets exactly what the single Ready to ship… edit
 *     writes (Admin::stay_ready(), the same checks and the same History
 *     entry with its own Undo), one message for all; the capability and
 *     the nonce of the single edit; no stock written.
 *  4. The screen: tick boxes, tick all shown, a native date input, Set;
 *     fits at phone width.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/bulk-ready-test.php
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/fake-shop-orders.php';
require_once dirname( __DIR__ ) . '/class-line-dates.php';
require_once dirname( __DIR__ ) . '/class-line-dates-shop.php';
require_once dirname( __DIR__ ) . '/class-past-due.php';
require_once dirname( __DIR__ ) . '/class-app-board.php';

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Admin_Workbook;
use FisHotel\Misc\Sections\Clean_Room\App_Board;
use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Line_Dates;
use FisHotel\Misc\Sections\Clean_Room\Loss_Stock;
use FisHotel\Misc\Sections\Clean_Room\Past_Due;
use FisHotel\Misc\Sections\Clean_Room\Public_Facts;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Reserve_Shop;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Ship_Lines;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

foreach ( array( 'esc_html_e', 'esc_attr_e' ) as $fh_fn ) {
	if ( ! function_exists( $fh_fn ) ) {
		eval( 'function ' . $fh_fn . '( $text, $domain = null ) { echo ' . ( 'esc_html_e' === $fh_fn ? 'esc_html' : 'esc_attr' ) . '( $text ); }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test stubs.
	}
}
function br_attr( $name, $a, $b, $echo ) {
	$out = (string) $a === (string) $b ? ' ' . $name . '="' . $name . '"' : '';
	if ( $echo ) {
		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed attribute.
	}
	return $out;
}
if ( ! function_exists( 'selected' ) ) {
	function selected( $a, $b = true, $echo = true ) {
		return br_attr( 'selected', $a, $b, $echo );
	}
}
if ( ! function_exists( 'checked' ) ) {
	function checked( $a, $b = true, $echo = true ) {
		return br_attr( 'checked', $a, $b, $echo );
	}
}
if ( ! function_exists( 'disabled' ) ) {
	function disabled( $a, $b = true, $echo = true ) {
		return br_attr( 'disabled', $a, $b, $echo );
	}
}
add_filter( 'fishotel_cleanroom_batch_present', 'br_true' );
function br_true() {
	return true;
}
if ( ! class_exists( 'FST_Shipment' ) ) {
	class FST_Shipment { // phpcs:ignore
		public static function get_by_order( $order_id ) {
			return array();
		}
	}
}

/** The shop's stock, asked for nothing: every call is written down. */
class BR_No_Stock {
	public $calls = array();
	public function __call( $name, $args ) {
		$this->calls[] = $name;
		return null;
	}
}

$GLOBALS['fh_now'] = '2026-12-03 09:00:00';
$today             = '2026-12-03';

/** A group as the screens hydrate it: in a Clean Room tank, received 11-13-26, finished QT 11-20, Ready to ship 11-30. */
function br_early( array $more = array() ) {
	return array_merge(
		array(
			'id'                   => 1,
			'species'              => 'Invented Early Goby',
			'size_label'           => null,
			'status'               => 'cleared',
			'qty_live'             => 2,
			'checkin_date'         => '2026-11-13',
			'checkin_unknown'      => false,
			'cleared_date'         => '2026-11-20',
			'cleared_unknown'      => false,
			'sale_ready_date'      => '2026-11-30',
			'sale_ready_suggested' => '2026-12-11',
			'sale_ready'           => true,
			'ready_in_spa'         => false,
			'stand_area'           => 'clean',
			'tank_number'          => 112,
		),
		$more
	);
}

/* ------------------------------------------------------------------ */
echo "1. Earlier than 28 days after Received: the owner's choice, never \"action needed\"\n";

check( 'the early case is no longer one of the past-due cases', ! in_array( Past_Due::EARLY, Past_Due::CASES, true ) && array( 'finish', 'finish_after_ready', 'ready_spa', 'suggested', 'record' ) === Past_Due::CASES ); // finish_after_ready: 0.46.39 (a late medication run moved the move past the Ready to ship day).
check_same( 'an early group in a Clean Room tank, its Ready to ship day passed: no reason at all', array(), Past_Due::reasons( br_early(), $today, '2026-11-28' ) );
check_same( '… nor on the day itself, nor before it', array( array(), array() ), array( Past_Due::reasons( br_early( array( 'sale_ready_date' => '2026-12-03' ) ), $today, '2026-11-28' ), Past_Due::reasons( br_early( array( 'sale_ready_date' => '2026-12-05' ) ), $today, '2026-11-28' ) ) );
$note = Past_Due::notes( br_early(), $today );
check_same( 'instead a quiet note on the group: what it is, "your choice", nothing to do', array( array( 'case' => 'early', 'due' => '2026-11-30', 'text' => 'Ready to ship 11-30-26 is earlier than 28 days after Received (your choice)', 'short' => 'early (your choice)' ) ), $note );
check( '… the note never tells anyone to change anything, and never says "too early" or "action"', ! preg_match( '/change|set the|too early|action|past due/i', (string) ( $note[0]['text'] ?? '' ) ) );
$before = Past_Due::notes( br_early( array( 'checkin_date' => '2026-10-01', 'cleared_date' => '2026-11-25', 'sale_ready_date' => '2026-11-20' ) ), $today );
check_same( 'a Ready to ship day before the Finished QT day (but 28 days after Received): the note says that', 'Ready to ship 11-20-26 is before its Finished QT day 11-25-26 (your choice)', $before[0]['text'] ?? '' );
check_same( '… and that is no reason either', array(), Past_Due::reasons( br_early( array( 'checkin_date' => '2026-10-01', 'cleared_date' => '2026-11-25', 'sale_ready_date' => '2026-11-20' ) ), $today, '2026-10-16' ) );
check_same( 'the note follows the shop\'s own days setting (14 days: 11-30 counts, no note)', array(), Past_Due::notes( br_early(), $today, null, 14 ) );
check_same( '… and says the setting\'s days', 'Ready to ship 11-30-26 is earlier than 21 days after Received (your choice)', Past_Due::notes( br_early( array( 'checkin_date' => '2026-11-12' ) ), $today, null, 21 )[0]['text'] ?? '' );
check_same( 'a Ready to ship day 28 days after Received or later: no note', array(), Past_Due::notes( br_early( array( 'sale_ready_date' => '2026-12-11' ) ), $today ) );
check_same( 'never a note for a closed group, one with no fish left, or one with no Received day', array( array(), array(), array() ), array( Past_Due::notes( br_early( array( 'status' => 'closed' ) ), $today ), Past_Due::notes( br_early( array( 'qty_live' => 0 ) ), $today ), Past_Due::notes( br_early( array( 'checkin_unknown' => true ) ), $today ) ) );

// Every other case stays exactly as it was (the words pinned by past-due-test.php too).
$spa = br_early( array( 'status' => 'in_qt', 'cleared_date' => null, 'stand_area' => 'spa', 'sale_ready_date' => '2026-12-20', 'sale_ready' => false ) );
check_same( '(a) the Clean Room move late, still in the Spa: unchanged', array( 'finish', 'Clean Room move was due 11-28-26 — still in the Spa. Move the fish to a Clean Room tank when they are ready; that records Finished QT.' ), array( Past_Due::reasons( $spa, $today, '2026-11-28' )[0]['case'] ?? '', Past_Due::reasons( $spa, $today, '2026-11-28' )[0]['text'] ?? '' ) );
$rs = Past_Due::reasons( br_early( array( 'stand_area' => 'spa', 'sale_ready_date' => '2026-12-01' ) ), $today, '2026-11-28' );
check_same( '(b) its Ready to ship day come while in a Spa tank: unchanged — even when that day is early', array( array( 'ready_spa' ), 'Ready to ship was due 12-01-26 — still in the Spa. Move the fish to a Clean Room tank, or change the Ready to ship day.' ), array( array_column( $rs, 'case' ), $rs[0]['text'] ?? '' ) );
check_same( '(c) no Ready to ship day, the suggested day passed: unchanged', array( 'suggested' ), array_column( Past_Due::reasons( br_early( array( 'sale_ready_date' => null, 'sale_ready_suggested' => '2026-12-01' ) ), $today, '' ), 'case' ) );
check_same( '(d) in a Clean Room tank with no Finished QT day: unchanged', array( 'record' ), array_column( Past_Due::reasons( br_early( array( 'status' => 'in_qt', 'cleared_date' => null, 'sale_ready_date' => '2026-12-20' ) ), $today, '' ), 'case' ) );

// A stored or hand-built reason of the old kind is not read back as one.
check_same( 'Past_Due::of() never reads an "early" entry as a reason', array(), Past_Due::of( br_early( array( 'past_due' => array( array( 'case' => 'early', 'due' => '2026-11-30', 'head' => 'x', 'todo' => 'y', 'text' => 'z' ) ) ) ) ) );

// The lists: the Today page, "N more", To do.
$many = array();
for ( $i = 1; $i <= 13; $i++ ) {
	$g               = br_early( array( 'id' => 700 + $i, 'species' => 'Invented Early Fish ' . $i ) );
	$g['past_due']   = Past_Due::reasons( $g, $today, '2026-11-28' );
	$g['ready_notes'] = Past_Due::notes( $g, $today );
	$many[]          = $g;
}
$late             = $spa;
$late['id']       = 799;
$late['past_due'] = Past_Due::reasons( $late, $today, '2026-11-28' );
$tanks            = array( array( 'number' => 112, 'occupants' => array_merge( $many, array( $late ) ) ) );
$lines            = Past_Due::today_lines( $tanks );
check_same( 'the Today page: thirteen early groups give no line and no "N more"; the one group late on its Clean Room move keeps its line', array( 'clean-room-pastdue-799' ), array_column( $lines, 'key' ) );
check( '… no Today line says "too early" or "Change the Ready to ship day"', false === strpos( (string) json_encode( $lines ), 'too early' ) && false === strpos( (string) json_encode( $lines ), 'Change the Ready to ship day' ) );
$list = Past_Due::todo_list( $tanks );
check_same( 'the To do list: only the late group', array( 799 ), array_column( $list['groups'], 'id' ) );
check_same( 'a board line of early groups: nothing red', array(), Past_Due::of_line( $many ) );
check_same( 'the counters: 1 group past due (not 14)', 1, Admin::totals( $tanks )['past_due'] ?? null );
check_same( 'the red sentence beside an early group: none', '', Admin::past_due_html( Past_Due::of( $many[0] ), true ) );
$html = Admin::ready_note_html( Past_Due::notes_of( $many[0] ) );
check( 'the grey note: muted, not red, no tag', false !== strpos( $html, 'fh-cr-choice' ) && false !== strpos( $html, 'fh-cr-muted' ) && false === strpos( $html, 'fh-cr-pastdue' ) && false === strpos( $html, 'fh-cr-action' ) && false !== strpos( $html, 'Ready to ship 11-30-26 is earlier than 28 days after Received (your choice)' ), $html );
check_same( 'no note, no markup', '', Admin::ready_note_html( array() ) );

// Through the room, the Fish groups tab, the board and the phone.
$store                           = new Fake_Store();
$store->buildings[6]['schedule'] = '14 Day CF';
$settings                        = Settings::get();
$protocols                       = Settings::protocols();
function br_fresh() {
	Reserve_Shop::reset();
	Reserve_Shop::flush();
	Ship_Lines::flush();
}
/** A group received into $from on $day, moved to $to on $moved, with its own Ready to ship day $sale. */
function br_place( Fake_Store $store, $from, $species, $day, $to = 0, $moved = '', $sale = '' ) {
	global $today, $settings;
	$tank = $store->tank_by_number( $from );
	$id   = $store->create_stay( array( 'species' => $species, 'checkin_date' => $day, 'tank_id' => (int) $tank['id'], 'source' => 'manual' ) );
	$store->record_event( $id, array( 'type' => 'arrival', 'qty' => 2, 'to_tank_id' => (int) $tank['id'], 'event_at' => Front_Desk::event_at_for_date( $day, $today ) ), $today, $settings );
	if ( $to ) {
		$store->record_event( $id, array( 'type' => 'move', 'from_tank_id' => (int) $tank['id'], 'to_tank_id' => (int) $store->tank_by_number( $to )['id'], 'event_at' => \FisHotel\Misc\Sections\Clean_Room\Store::site_noon_utc( $moved ) ), $today, $settings );
	}
	if ( '' !== $sale ) {
		$store->record_event( $id, array( 'type' => 'note', 'note' => Replay::NOTE_SALE_READY . $sale, 'event_at' => gmdate( 'Y-m-d H:i:s', time() - 3600 ) ), $today, $settings );
	}
	return $id;
}
$ids = array(
	'early' => br_place( $store, 621, 'Invented Early Tang', '2026-11-13', 221, '2026-11-20', '2026-11-30' ),
	'late'  => br_place( $store, 521, 'Invented Late Goby', '2026-11-13', 0, '', '2026-12-20' ),
	'fine'  => br_place( $store, 621, 'Invented Fine Cardinal', '2026-11-01', 221, '2026-11-17', '2026-12-10' ),
);
br_fresh();
$room = $store->room( $today, $settings, $protocols );
$occ  = array();
foreach ( $room['tanks'] as $tank ) {
	foreach ( $tank['occupants'] as $stay ) {
		$occ[ (int) $stay['id'] ] = $stay;
	}
}
check_same( 'the room: the early tang has no reason and one note; the late goby keeps its red line', array( array(), array( 'early' ), array( 'finish' ), array() ), array( Past_Due::cases( $occ[ $ids['early'] ] ), array_column( Past_Due::notes_of( $occ[ $ids['early'] ] ), 'case' ), Past_Due::cases( $occ[ $ids['late'] ] ), Past_Due::notes_of( $occ[ $ids['fine'] ] ) ) );
check_same( 'the room\'s counter: 1 group past due', 1, Admin::totals( $room['tanks'] )['past_due'] ?? null );
check_same( 'the Today page from the room: one line, the goby\'s', array( 'clean-room-pastdue-' . $ids['late'] ), array_column( Past_Due::today_lines( $room['tanks'] ), 'key' ) );

$filters        = Admin::filters_from_request( array() );
$stays          = Admin::stays_tab_rows( $store, $filters, $today, $settings );
$tab            = 'stays';
$can_settings   = false;
$tables_ok      = true;
$show_closed    = false;
$closed_stays   = array();
$csv_url        = 'https://example.test/csv';
$xlsx_url       = '';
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
$early_row = $row_of( $ids['early'] );
check( 'the Fish groups row of the early tang: not marked, no tag, no red line — the grey note under its Ready to ship day', '' !== $early_row && false === strpos( $early_row, 'is-pastdue' ) && false === strpos( $early_row, 'fh-cr-action' ) && false === strpos( $early_row, 'fh-cr-pastdue' ) && false !== strpos( $early_row, 'Ready to ship 11-30-26 is earlier than 28 days after Received (your choice)' ), $early_row );
check( 'the late goby\'s row: still marked, still red', false !== strpos( $row_of( $ids['late'] ), 'is-pastdue' ) );
$past_rows = array_map( 'intval', array_column( Admin::stays_tab_rows( $store, Admin::filters_from_request( array( 'past_due' => '1' ) ), $today, $settings ), 'id' ) );
check_same( 'the "Past due (action needed)" filter: the goby only', array( $ids['late'] ), $past_rows );

br_fresh();
$app  = App_Board::collect( $store, $today );
$json = (string) json_encode( $app );
check( 'the phone app\'s Board: the early tang\'s tank 221 is not marked, and no "too early" anywhere', false === strpos( $json, 'too early' ) && 1 === preg_match( '/"number":221[^{}]*"pastDue":false|"pastDue":false[^{}]*"number":221/', $json ), substr( $json, 0, 400 ) );
br_fresh();
$screen = Front_Desk::screen_from( $store, 221, $settings, $today );
$tang   = null;
foreach ( $screen['tank']['occupants'] as $o ) {
	if ( (int) $o['stayId'] === (int) $ids['early'] ) {
		$tang = $o;
	}
}
check_same( 'the phone\'s tank screen: the early tang has no tag and no red line', array( '', array(), array() ), array( $tang['actionLabel'] ?? null, $tang['pastDue'] ?? null, $tang['pastDueCases'] ?? null ) );

/* ------------------------------------------------------------------ */
echo "2. What customers are shown does not change\n";

// Pinned from the code as it was before this change (0.46.31): an early group, plain and with a Coming Soon moment.
$cust = array(
	'status'               => 'cleared',
	'qty_live'             => 2,
	'checkin_date'         => '2026-11-13',
	'cleared_date'         => '2026-11-20',
	'sale_ready_date'      => '2026-11-30',
	'sale_ready_suggested' => '2026-12-11',
);
check_same( 'the invoice line\'s days (Line_Dates::group): checked in, Ready to ship 11-30-26 planned', array( 'state' => 'checked_in', 'checkin' => '2026-11-13', 'expected' => null, 'released' => null, 'ready_planned' => '2026-11-30' ), Line_Dates::group( $cust, array( 'today' => $today, 'days' => 28, 'clean' => true, 'stayed' => true ) ) );
check_same( '… with a Coming Soon moment on that day: in quarantine, 11-30-26 planned', array( 'state' => 'in_quarantine', 'checkin' => '2026-11-13', 'expected' => null, 'released' => null, 'ready_planned' => '2026-11-30' ), Line_Dates::group( $cust, array( 'today' => $today, 'days' => 28, 'clean' => true, 'stayed' => true, 'cs' => true, 'moment_day' => '2026-11-30' ) ) );
$g = array( 'status' => 'cleared', 'checkin_date' => '2026-11-13', 'cleared_date' => '2026-11-20', 'sale_ready_date' => '2026-11-30', 'clean' => true, 'stayed' => true, 'named' => false );
check_same( 'the fish page\'s rule (Public_Facts::judge): short of the days, as before', array( 'kind' => 'X', 'reason' => 'short', 'data' => array( 'sale' => '2026-11-30', 'checkin' => '2026-11-13' ) ), Public_Facts::judge( $g, array( 'today' => $today, 'days' => 28, 'cs' => false, 'moment_day' => '', 'window_end' => '2026-12-17' ) ) );
check_same( '… with a Coming Soon moment: cs_short, as before', array( 'kind' => 'P', 'reason' => 'cs_short', 'data' => array( 'moment' => '2026-11-30', 'checkin' => '2026-11-13' ) ), Public_Facts::judge( $g, array( 'today' => $today, 'days' => 28, 'cs' => true, 'moment_day' => '2026-11-30', 'window_end' => '2026-12-17' ) ) );
check_same( 'the customers\' 28 days are still 28', 28, Public_Facts::DAYS );
$cust_src = '';
foreach ( array( 'class-public-facts.php', 'class-line-dates.php', 'class-line-dates-shop.php' ) as $f ) {
	$cust_src .= (string) file_get_contents( dirname( __DIR__ ) . '/' . $f );
}
$shop_src = $cust_src . (string) file_get_contents( dirname( __DIR__ ) . '/class-public-store.php' ) . (string) file_get_contents( dirname( __DIR__ ) . '/class-reserve.php' );
check( 'nothing a customer reads knows of Past_Due', false === stripos( $cust_src, 'Past_Due' ) );
check( '… nor of the note or the bulk edit (the fish page, the invoice line, what is offered for sale)', false === strpos( $shop_src, 'ready_notes' ) && false === strpos( $shop_src, 'notes_of' ) && false === strpos( $shop_src, 'your choice' ) && false === strpos( $shop_src, 'stays_ready' ) );

/* ------------------------------------------------------------------ */
echo "3. Bulk edit: the Ready to ship day of every ticked group, as one group's edit does it\n";

$shop             = new BR_No_Stock();
Loss_Stock::$shop = $shop;
$on               = $settings;
$on[ Loss_Stock::SETTING ] = true; // The stock switch on: still nothing is asked of the shop.
$at               = gmdate( 'Y-m-d H:i:s', time() - 60 ); // After the groups' own days written while placing them, before any Undo.
$base             = array( 'actor_id' => 7, 'source' => 'manual', 'event_at' => $at );
$b                = new Fake_Store();
$g1               = br_place( $b, 621, 'Invented Bulk Tang', '2026-11-13', 221, '2026-11-20', '2026-11-30' );
$g2               = br_place( $b, 621, 'Invented Bulk Wrasse', '2026-11-10', 221, '2026-11-24', '' );
$g3               = br_place( $b, 521, 'Invented Bulk Goby', '2026-11-15', 0, '', '2026-12-08' );
$twin             = br_place( $b, 621, 'Invented Twin Tang', '2026-11-13', 221, '2026-11-20', '2026-11-30' );
$before_products  = (string) json_encode( $b->products );

// The single edit, for comparison: the twin gets 12-08 the one-group way.
$single = Admin::stay_ready( $b, $b->stay( $twin, $today, $on ), '2026-12-08', $base, $today, $on );
check_same( 'the single edit through the shared function: saved, its words as before', array( true, 'This group\'s own Ready to ship day is saved.' ), array( (bool) $single['ok'], $single['message'] ) );
/** The newest History entry of a group (the highest id). */
function br_last( Fake_Store $store, $id ) {
	global $today;
	$events = $store->events( (int) $id );
	usort(
		$events,
		static function ( $x, $y ) {
			return (int) $x['id'] <=> (int) $y['id'];
		}
	);
	return end( $events );
}
$twin_event = br_last( $b, $twin );

$out = Admin::stays_ready( $b, array( $g1, $g2, $g3, $g3, '0', 'x', 99999 ), '2026-12-08', $base, $today, $on );
check_same( 'set for the tang and the wrasse; the goby already had that day; a group no longer there is named', array( 2, array( $g3, 99999 ) ), array( $out['set'], array_column( $out['skipped'], 'id' ) ) );
check_same( 'one message: how many, then each one not changed with why', 'Ready to ship day 12-08-26 set for 2 fish groups. Not changed: Invented Bulk Goby, tank 521 — it already has that day; group #99999 — that group is no longer there.', $out['message'] );
foreach ( array( $g1, $g2 ) as $gid ) {
	$s = $b->stay( $gid, $today, $on );
	$e = br_last( $b, $gid );
	check_same( 'group ' . $gid . ': its own day is 12-08-26 and its History has exactly the single edit\'s entry', array( '2026-12-08', 'note', Replay::NOTE_SALE_READY . '2026-12-08', 7, 'manual', $at ), array( $s['sale_ready_override'], $e['type'], $e['note'], (int) $e['actor_id'], $e['source'], $e['event_at'] ) );
	check_same( '… the same entry as the one-group edit wrote', array( $twin_event['type'], $twin_event['note'], $twin_event['source'] ), array( $e['type'], $e['note'], $e['source'] ) );
}
check_same( 'the goby, already on 12-08: nothing written (its arrival and its own day only)', 2, count( $b->events( $g3 ) ) );
// Each group's own Undo.
$e1   = br_last( $b, $g1 );
$later = $base; // The store stamps an Undo with the time it is pressed.
$undo  = Admin::stay_undo( $b, $b->stay( $g1, $today, $on ), $e1, $later, $today, $on );
check_same( 'Undo on one group gives back its own day (11-30-26) and leaves the other as set', array( true, '2026-11-30', '2026-12-08' ), array( (bool) $undo['ok'], $b->stay( $g1, $today, $on )['sale_ready_override'], $b->stay( $g2, $today, $on )['sale_ready_override'] ) );
$e2    = br_last( $b, $g2 );
$undo2 = Admin::stay_undo( $b, $b->stay( $g2, $today, $on ), $e2, $later, $today, $on );
check_same( '… and the other\'s Undo gives back none (the fish order\'s day applies)', array( true, null ), array( (bool) $undo2['ok'], $b->stay( $g2, $today, $on )['sale_ready_override'] ) );

// The same refusals as the single edit, said once for all.
$r = Admin::stays_ready( $b, array( $g1 ), '', $base, $today, $on );
check_same( 'no day picked: refused, nothing written (one group\'s "remove" is not offered in bulk)', array( false, 'Pick a Ready to ship day.', 0 ), array( $r['ok'], $r['message'], $r['set'] ) );
$bad = Admin::stays_ready( $b, array( $g1 ), 'soon', $base, $today, $on );
check_same( 'not a date: the single edit\'s words', array( false, 'That is not a date.' ), array( $bad['ok'], $bad['message'] ) );
$far = Admin::stays_ready( $b, array( $g1 ), '2031-01-01', $base, $today, $on );
check_same( 'out of range: the single edit\'s words', array( false, \FisHotel\Misc\Dates::why_not( '2031-01-01', Replay::SALE_DATE_MIN, Replay::sale_date_max( $today ) ) ), array( $far['ok'], $far['message'] ) );
$none = Admin::stays_ready( $b, array(), '2026-12-08', $base, $today, $on );
check_same( 'no group ticked: refused', array( false, 'Tick at least one fish group.' ), array( $none['ok'], $none['message'] ) );
$events_now = (string) json_encode( $b->events );
Admin::stays_ready( $b, array( $g1 ), '2031-01-01', $base, $today, $on );
check( 'a refused day writes nothing', (string) json_encode( $b->events ) === $events_now );
$cap = Admin::stays_ready( $b, range( 1, Admin::BULK_MAX + 1 ), '2026-12-08', $base, $today, $on );
check_same( 'more groups than one press may set: refused whole', array( false, 0 ), array( $cap['ok'], (int) ( $cap['set'] ?? 0 ) ) );
check( 'a day earlier than 28 days after Received is set like any other (the owner\'s choice)', Admin::stays_ready( $b, array( $g2 ), '2026-11-26', array_merge( $base, array( 'event_at' => gmdate( 'Y-m-d H:i:s', time() + 5 ) ) ), $today, $on )['set'] === 1 && '2026-11-26' === $b->stay( $g2, $today, $on )['sale_ready_override'] );

check_same( 'no stock: the shop was asked nothing, products untouched, only notes written', array( array(), $before_products ), array( $shop->calls, (string) json_encode( $b->products ) ) );
$types = array();
foreach ( $b->events as $ev ) {
	$types[ (string) $ev['type'] ] = true;
}
check_same( '… the store holds arrivals, moves and notes — nothing else (no loss, no sold, no count)', array( 'arrival', 'move', 'note' ), array_values( array_intersect( array( 'arrival', 'move', 'note' ), array_keys( $types ) ) ) );
check( '… and no loss / sold / count event anywhere', ! isset( $types['loss'] ) && ! isset( $types['sold'] ) && ! isset( $types['count'] ) );
$admin_src = (string) file_get_contents( dirname( __DIR__ ) . '/class-admin.php' );
preg_match( '/public static function stay_ready\(.*?\n\t}\n/s', $admin_src, $m1 );
preg_match( '/public static function stays_ready\(.*?\n\t}\n/s', $admin_src, $m2 );
preg_match( '/public function ajax_stays_ready\(.*?\n\t}\n/s', $admin_src, $m3 );
$bulk_src = ( $m1[0] ?? '' ) . ( $m2[0] ?? '' ) . ( $m3[0] ?? '' );
check( 'the code of the edit: no stock setter, no Loss_Stock, no order, no product save', '' !== ( $m1[0] ?? '' ) && '' !== ( $m2[0] ?? '' ) && '' !== ( $m3[0] ?? '' ) && ! preg_match( '/set_stock|wc_update_product_stock|_stock[\'"]|Loss_Stock|wc_get_order|->save\(|update_post_meta|wp_update_post/', $bulk_src ) );
check( 'the single edit and the bulk edit go through one function (Admin::stay_ready)', 1 === preg_match( "/case 'ready':\s*\\\$outcome = self::stay_ready\(/", $admin_src ) && false !== strpos( $m2[0] ?? '', 'self::stay_ready(' ) );

// The reminder about a product's Coming Soon countdown, said once per product.
// The countdown must still be running by the real clock (the note reads time()),
// so its end is 30 days from now, never a day written here.
$GLOBALS['br_release'] = array( 4401 => time() + 30 * 86400 );
if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( $id, $key = '', $single = false ) {
		return Public_Facts::RELEASE_META === $key ? ( $GLOBALS['br_release'][ (int) $id ] ?? '' ) : '';
	}
}
if ( ! function_exists( 'get_the_title' ) ) {
	function get_the_title( $id ) {
		return 'Invented Countdown Fish';
	}
}
$p1 = br_place( $b, 621, 'Invented Countdown Fish', '2026-11-13' );
$p2 = br_place( $b, 522, 'Invented Countdown Fish', '2026-11-13' );
$b->update_stay_fields( $p1, array( 'product_id' => 4401 ) );
$b->update_stay_fields( $p2, array( 'product_id' => 4401 ) );
$GLOBALS['fh_now'] = '2026-12-03 09:00:00';
$rem = Admin::stays_ready( $b, array( $p1, $p2 ), '2026-12-12', $base, $today, $on );
check( 'a product whose Coming Soon countdown ends on another day: the single edit\'s reminder, once', 2 === $rem['set'] && 1 === substr_count( $rem['message'], 'The Coming Soon countdown of ' ), $rem['message'] );

// The AJAX endpoint: the single edit's capability and nonce, then the request.
$call = static function ( array $post ) {
	$_POST    = $post;
	$_REQUEST = $post;
	try {
		( new Admin() )->ajax_stays_ready();
	} catch ( Fh_Test_Json $reply ) {
		return $reply;
	}
	return null;
};
$post = array( 'stay_ids' => array( (string) $g1 ), 'date' => '2026-12-09' );
$GLOBALS['fh_current_user'] = 9;
$reply                      = $call( array_merge( $post, array( 'nonce' => wp_create_nonce( Admin::NONCE_AJAX ) ) ) );
check( 'without the capability → 403, whatever the nonce', $reply instanceof Fh_Test_Json && false === $reply->success && 403 === $reply->status );
$GLOBALS['fh_user_caps'][ \FisHotel\Misc\Sections\Clean_Room\Clean_Room::CAPABILITY ] = array( 7 );
$GLOBALS['fh_current_user'] = 7;
$reply                      = $call( array_merge( $post, array( 'nonce' => 'wrong' ) ) );
check( 'with a wrong nonce → 403', $reply instanceof Fh_Test_Json && 403 === $reply->status && 'bad nonce' === $reply->getMessage() );
$reply = $call( $post );
check( 'without a nonce → 403', $reply instanceof Fh_Test_Json && 403 === $reply->status );
check( 'registered as its own AJAX action, beside the single edit', 1 === preg_match( "/add_action\( 'wp_ajax_fishotel_cleanroom_stays_ready', array\( \\\$this, 'ajax_stays_ready' \) \);/", $admin_src ) );
check( '… reads the ticked ids and the day as posted, and answers with the one message', false !== strpos( $m3[0] ?? '', "check_ajax_referer( self::NONCE_AJAX, 'nonce' )" ) && false !== strpos( $m3[0] ?? '', 'current_user_can( Clean_Room::CAPABILITY )' ) && false !== strpos( $m3[0] ?? '', 'Dates::field(' ) );
$_POST    = array();
$_REQUEST = array();

/* ------------------------------------------------------------------ */
echo "4. The screen\n";

check( 'a tick box on each open group\'s row, carrying its id', 1 === preg_match( '/<input type="checkbox" class="fh-cr-tick__box" value="' . $ids['early'] . '"[^>]*aria-label="[^"]+"/', $early_row ), $early_row );
check( 'the bar: "Tick all shown", a native date input, Set', 1 === preg_match( '/class="fh-cr-bulk"/', $stays_html ) && 1 === preg_match( '/<input type="checkbox" class="fh-cr-bulk__all"/', $stays_html ) && 1 === preg_match( '/<input type="date"[^>]*class="[^"]*fh-cr-bulk__date[^"]*"[^>]*min="' . preg_quote( Replay::SALE_DATE_MIN, '/' ) . '"[^>]*max="' . preg_quote( Replay::sale_date_max( $today ), '/' ) . '"/', $stays_html ) && 1 === preg_match( '/<button type="button" class="button button-primary fh-cr-bulk__set"[^>]*>Set<\/button>/', $stays_html ) );
check( '… its words: "For the ticked groups: Ready to ship day"', false !== strpos( $stays_html, 'For the ticked groups: Ready to ship day' ) );
check( 'never a typed date box or a prompt for the day', false === strpos( $stays_html, 'fh-cr-bulk__date" type="text"' ) && 1 !== preg_match( '/fh-cr-bulk[^>]*type="text"/', $stays_html ) );
$closed_html = '';
$show_closed = true;
$closed_stays = array( array_merge( $stays[0], array( 'id' => 9998, 'status' => 'closed' ) ) );
ob_start();
include FISHOTEL_MISC_PATH . 'includes/sections/clean-room/views/stays.php';
$closed_html = (string) ob_get_clean();
check( 'no tick box on a closed group (history, not edited)', false === strpos( $closed_html, 'value="9998"' ) || 1 !== preg_match( '/fh-cr-tick__box" value="9998"/', $closed_html ) );
$css = (string) file_get_contents( dirname( __DIR__ ) . '/css/clean-room-admin.css' );
check( 'the look: the bar wraps at phone width, the grey note is muted', 1 === preg_match( '/\.fh-cr-bulk\s*\{[^}]*flex-wrap:\s*wrap/', $css ) && 1 === preg_match( '/\.fh-cr-choice\s*\{/', $css ) && 1 === preg_match( '/@media \(max-width: 600px\)\s*\{[^@]*\.fh-cr-bulk/s', $css ) );
$js = (string) file_get_contents( dirname( __DIR__ ) . '/js/clean-room-admin.js' );
check( 'the page posts the ticked ids and the day to fishotel_cleanroom_stays_ready with the page\'s nonce', false !== strpos( $js, "'fishotel_cleanroom_stays_ready'" ) && false !== strpos( $js, 'bulkReadyFields(' ) );

/* ------------------------------------------------------------------ */
echo "5. After the review and the walk\n";

// The note's edges (the old early case's, kept): none on the Ready to ship day itself, none for Finished QT on the
// Received day, none for a group standing in the Spa; one the day after.
check_same( 'the note: not on the Ready to ship day itself (only once it has passed)', array(), Past_Due::notes( br_early( array( 'sale_ready_date' => '2026-12-03' ) ), $today, 'clean' ) );
check_same( '… but the day after it, yes', array( 'early' ), array_column( Past_Due::notes( br_early( array( 'sale_ready_date' => '2026-12-02' ) ), $today, 'clean' ), 'case' ) );
check_same( 'the note: none when Finished QT is the Received day (no real QT on record)', array(), Past_Due::notes( br_early( array( 'cleared_date' => '2026-11-13' ) ), $today, 'clean' ) );
check_same( 'the note: none for a group standing in the Spa (that is a red line of its own)', array(), Past_Due::notes( br_early(), $today, 'spa' ) );
check_same( '… nor for one standing nowhere known', array(), Past_Due::notes( br_early(), $today, '' ) );
check_same( 'the grey note is escaped', '<span class="fh-cr-sub fh-cr-muted fh-cr-choice">Ready &lt;b&gt;x&lt;/b&gt;</span>', Admin::ready_note_html( array( array( 'text' => 'Ready <b>x</b>' ) ) ) );

$c    = new Fake_Store();
$c1   = br_place( $c, 621, 'Invented Fix Tang', '2026-11-13', 221, '2026-11-20', '2026-11-30' );
$c2   = br_place( $c, 621, 'Invented Fix Wrasse', '2026-11-13', 221, '2026-11-20', '2026-11-30' );
$c3   = br_place( $c, 621, 'Invented Fix Goby', '2026-11-13', 221, '2026-11-20', '2026-11-30' );
$late = br_place( $c, 521, 'Invented New Blenny', '2026-12-02' );
$gone = br_place( $c, 621, 'Invented Gone Hawkfish', '2026-11-13', 221, '2026-11-20' );
$c->record_event( $gone, array( 'type' => 'loss', 'qty' => 2, 'event_at' => gmdate( 'Y-m-d H:i:s', time() - 1800 ) ), $today, $on );
check_same( '(setup) the hawkfish group is closed', 'closed', (string) ( $c->stay( $gone, $today, $on )['status'] ?? '' ) );

// Exactly BULK_MAX groups: allowed (more is refused whole). Groups not there are named — the list is cut at 20.
$max = Admin::stays_ready( $c, range( 100001, 100000 + Admin::BULK_MAX ), '2026-12-08', $base, $today, $on );
check_same( 'exactly ' . Admin::BULK_MAX . ' groups: not refused', array( true, 0, Admin::BULK_MAX ), array( $max['ok'], $max['set'], count( $max['skipped'] ) ) );
check( '… the "Not changed" list names the first 20 and counts the rest', 20 === substr_count( $max['message'], 'that group is no longer there' ) && false !== strpos( $max['message'], '… and ' . ( Admin::BULK_MAX - 20 ) . ' more' ) && strlen( $max['message'] ) < 2000, substr( $max['message'], 0, 300 ) . ' … (' . strlen( $max['message'] ) . ' bytes)' );
check( 'nothing set: the message starts "Nothing changed", never "set for 0 fish groups"', 0 === strpos( $max['message'], 'Nothing changed' ) && false === strpos( $max['message'], 'set for 0' ), substr( $max['message'], 0, 120 ) );

// A closed group's id (a tampered request, or a page left open): named, not written.
$closed_before = count( $c->events( $gone ) );
$cl = Admin::stays_ready( $c, array( $gone ), '2026-12-08', $base, $today, $on );
check_same( 'a closed group: named "that group is closed", nothing written', array( 0, 'Nothing changed: Invented Gone Hawkfish, tank 221 — that group is closed.', $closed_before ), array( $cl['set'], $cl['message'], count( $c->events( $gone ) ) ) );

// A day before a group's Received day (Tick all shown with a newer group among them): that one is not set.
$bf = Admin::stays_ready( $c, array( $c1, $late ), '2026-11-28', $base, $today, $on );
check_same( 'a day before the group\'s Received day: that group is named and left as it was; the others are set', array( 1, 'Ready to ship day 11-28-26 set for 1 fish group. Not changed: Invented New Blenny, tank 521 — it was Received 12-02-26, after that day.', null, '2026-11-28' ), array( $bf['set'], $bf['message'], $c->stay( $late, $today, $on )['sale_ready_override'], $c->stay( $c1, $today, $on )['sale_ready_override'] ) );

// Fish held for customers' orders in a group whose day moves past today: named, so it can be undone.
$held = array(
	$c2 => array( 'qty' => 1, 'orders' => array( '4501', '4502' ) ),
	$c3 => array( 'qty' => 0, 'orders' => array() ),
);
$hd = Admin::stays_ready( $c, array( $c2, $c3 ), '2026-12-16', $base, $today, $on, $held );
check_same( 'a group holding fish for orders, its day moved after today: set, and named under "Look again" with the orders', array( 2, 'Ready to ship day 12-16-26 set for 2 fish groups. Look again — these hold fish for customers\' orders, which now wait for 12-16-26: Invented Fix Wrasse, tank 221 (order #4501, #4502). Undo one from History if that was not meant.' ), array( $hd['set'], $hd['message'] ) );
$hd2 = Admin::stays_ready( $c, array( $c2 ), '2026-12-03', $base, $today, $on, $held );
check( '… a day of today or earlier: no "Look again"', 1 === $hd2['set'] && false === strpos( $hd2['message'], 'Look again' ), $hd2['message'] );

// A failure part-way through: the groups already set are still reported, and the rest named.
class BR_Throwing_Store extends Fake_Store {
	public $writes = 0;
	public $throw_at = 0;
	public $after = false;
	public function record_event( $stay_id, array $event, $today, array $settings ) {
		if ( 'note' === (string) ( $event['type'] ?? '' ) && ++$this->writes === $this->throw_at ) {
			if ( $this->after ) {
				parent::record_event( $stay_id, $event, $today, $settings ); // Written, then the replay fails.
			}
			throw new \RuntimeException( 'Deadlock found when trying to get lock' );
		}
		return parent::record_event( $stay_id, $event, $today, $settings );
	}
}
$t  = new BR_Throwing_Store();
$tg = array();
foreach ( array( 'One', 'Two', 'Three', 'Four', 'Five' ) as $w ) {
	$tg[] = br_place( $t, 621, 'Invented Q' . $w, '2026-11-13', 221, '2026-11-20', '2026-11-30' );
}
$t->writes   = 0;
$t->throw_at = 3;
$th          = Admin::stays_ready( $t, $tg, '2026-12-09', $base, $today, $on );
check_same( 'the 3rd write fails: 4 set, the 3rd named "it could not be saved — try again", no exception out', array( true, 4, array( $tg[2] ), 'Ready to ship day 12-09-26 set for 4 fish groups. Not changed: Invented QThree, tank 221 — it could not be saved — try again.' ), array( $th['ok'], $th['set'], array_column( $th['skipped'], 'id' ), $th['message'] ) );
$t->writes   = 0;
$t->throw_at = 2;
$t->after    = true;
$th2         = Admin::stays_ready( $t, $tg, '2026-12-10', $base, $today, $on );
check_same( 'a write that went in before the failure is counted as set (read again)', array( 5, array() ), array( $th2['set'], $th2['skipped'] ) );

// The request itself, past the nonce: the History entry says "manual" and the reloaded tab gets the message.
Admin::$bulk_store            = $c;
$GLOBALS['fh_current_user']   = 7;
$GLOBALS['fh_transients']     = array();
$reply                        = $call( array( 'stay_ids' => array( (string) $c1 ), 'date' => '2026-12-11', 'nonce' => wp_create_nonce( Admin::NONCE_AJAX ) ) );
$ev                           = br_last( $c, $c1 );
check_same( 'the request: answered, one entry written by hand ("manual"), by the user, the day as posted', array( true, 'manual', 7, Replay::NOTE_SALE_READY . '2026-12-11' ), array( $reply instanceof Fh_Test_Json && true === $reply->success, $ev['source'], (int) $ev['actor_id'], $ev['note'] ) );
check_same( '… and the reloaded tab shows the same words (the flash)', array( 'message' => 'Ready to ship day 12-11-26 set for 1 fish group.', 'ok' => true ), get_transient( Admin_Workbook::FLASH_TRANSIENT . '7' ) );
Admin::$bulk_store = null;
$_POST             = array();
$_REQUEST          = array();

fh_finish();
