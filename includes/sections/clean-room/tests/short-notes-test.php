<?php
/**
 * Short notes in narrow places (the owner: "Is there any way we can
 * shorten the notes — that is a lot of text jammed into a tiny space").
 *
 *  1. The grey early note on the Fish groups row: a short grey label
 *     ("early (your choice)"), the full sentence as its title and, by a
 *     tap or a key, under it (Admin::ready_note_html( …, true )). Never
 *     red, never an instruction. The product's Systems box keeps the full
 *     sentence.
 *  2. "this group's own date" / "from its fish order" under the date:
 *     "own date" / "from its order", the long form as the title.
 *  3. Past-due lines on the Board's tank cards, the Fish groups table, the
 *     phone app's Board and the rows of the phone's tank screen: only the
 *     short head (what is late and since when), the whole sentence as the
 *     title and one tap away; the red mark and ACTION NEEDED unchanged.
 *     Today, To do, the product box and the group's own phone screen keep
 *     the full words.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/short-notes-test.php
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

use FisHotel\Misc\Sections\Shop_App\Screens;

/** The words a person sees without hovering or tapping: tags gone, hidden parts and titles dropped, one line per block. */
function sn_visible( $html ) {
	$html = preg_replace( '/<([a-z]+)[^>]*\shidden(?:="[^"]*")?[^>]*>.*?<\/\1>/s', '', (string) $html );
	$html = preg_replace( '/<span class="fh-cr-nowrap">([\\d-]+)<\/span>/', '$1', (string) $html ); // A date kept in one piece (0.46.46) is no line of its own.
	$html = preg_replace( '/<(br|\/span|\/button|\/a|\/div|\/p)[^>]*>/', "\n", (string) $html );
	$text = html_entity_decode( wp_strip_all_tags_sn( (string) $html ), ENT_QUOTES, 'UTF-8' );
	return array_values( array_filter( array_map( 'trim', explode( "\n", $text ) ), 'strlen' ) );
}
function wp_strip_all_tags_sn( $html ) {
	return preg_replace( '/<[^>]+>/', '', $html );
}
/** A cell of a row: the n-th <td> (0-based). */
function sn_cell( $row, $n ) {
	preg_match_all( '/<td[^>]*>(.*?)<\/td>/s', (string) $row, $m );
	return (string) ( $m[1][ $n ] ?? '' );
}

/* ------------------------------------------------------------------ */
echo "1. The early note: a short label, the sentence on hover and on a tap\n";

$note = Past_Due::notes( br_early(), $today );
check_same( 'the note carries its short label beside the sentence (the sentence unchanged)', array( 'early (your choice)', 'Ready to ship 11-30-26 is earlier than 28 days after Received (your choice)' ), array( $note[0]['short'] ?? '', $note[0]['text'] ?? '' ) );
$before = Past_Due::notes( br_early( array( 'checkin_date' => '2026-10-01', 'cleared_date' => '2026-11-25', 'sale_ready_date' => '2026-11-20' ) ), $today );
check_same( 'before the Finished QT day: the same short label "early (your choice)", the sentence says which day it is before', array( 'early (your choice)', 'Ready to ship 11-20-26 is before its Finished QT day 11-25-26 (your choice)' ), array( $before[0]['short'] ?? '', $before[0]['text'] ?? '' ) );
check( 'every short label is as short as "early (your choice)", so the narrow column never widens for one (no label wraps: it is one line)', strlen( 'early (your choice)' ) >= strlen( $note[0]['short'] ) && strlen( 'early (your choice)' ) >= strlen( $before[0]['short'] ) );
check( 'the short labels never tell anyone to do anything', ! preg_match( '/change|set |too early|action|past due/i', $note[0]['short'] . ' ' . $before[0]['short'] ) );

$g          = br_early();
$g['ready_notes'] = $note;
$short      = Admin::ready_note_html( Past_Due::notes_of( $g ), true );
$full       = Admin::ready_note_html( Past_Due::notes_of( $g ) );
check_same( 'the short note: one grey label is all that shows', array( 'early (your choice)' ), sn_visible( $short ) );
check( '… grey (muted, the grey note\'s class), never red, no tag', false !== strpos( $short, 'fh-cr-choice' ) && false !== strpos( $short, 'fh-cr-muted' ) && false === strpos( $short, 'fh-cr-pastdue' ) && false === strpos( $short, 'fh-cr-action' ), $short );
check( '… a button (keyboard and touch), the full sentence as its title', 1 === preg_match( '/<button type="button" class="fh-cr-short__head" title="Ready to ship 11-30-26 is earlier than 28 days after Received \(your choice\)" aria-expanded="false" aria-controls="(fh-cr-short-\d+)">early \(your choice\)<\/button>/', $short, $bm ), $short );
check( '… which opens the full sentence under it (hidden until then)', 1 === preg_match( '/<span class="fh-cr-short__more" id="' . preg_quote( $bm[1] ?? 'x', '/' ) . '" hidden>Ready to ship 11-30-26 is earlier than 28 days after Received \(your choice\)<\/span>/', $short ), $short );
check_same( 'where there is room (the product box), the full sentence as before', '<span class="fh-cr-sub fh-cr-muted fh-cr-choice">Ready to ship 11-30-26 is earlier than 28 days after Received (your choice)</span>', $full );
check_same( 'a short note is escaped too', array( 'early &lt;b&gt;' ), array( preg_match( '/>(early &lt;b&gt;)<\/button>/', Admin::ready_note_html( array( array( 'case' => 'early', 'text' => 'Ready <i>', 'short' => 'early <b>' ) ), true ), $em ) ? $em[1] : '' ) );
check( '… and so is its title', false !== strpos( Admin::ready_note_html( array( array( 'case' => 'early', 'text' => 'Ready "<i>"', 'short' => 'early' ) ), true ), 'title="Ready &quot;&lt;i&gt;&quot;"' ) );
check( 'a note with no short label (built elsewhere) shows its sentence', array( 'Ready x' ) === sn_visible( Admin::ready_note_html( array( array( 'case' => 'early', 'text' => 'Ready x' ) ), true ) ) );
$a = Admin::ready_note_html( Past_Due::notes_of( $g ), true );
$b = Admin::ready_note_html( Past_Due::notes_of( $g ), true );
preg_match( '/aria-controls="([^"]+)"/', $a, $ia );
preg_match( '/aria-controls="([^"]+)"/', $b, $ib );
check( 'every short note on a page has its own id', ! empty( $ia[1] ) && ! empty( $ib[1] ) && $ia[1] !== $ib[1] );

/* ------------------------------------------------------------------ */
echo "2. Where the date comes from: short, the long form as the title\n";

$own   = Admin::sale_words( br_early( array( 'sale_date_source' => Replay::SALE_OWN ) ) );
$batch = Admin::sale_words( br_early( array( 'sale_date_source' => 'batch' ) ) );
check_same( 'the long forms are unchanged (the product box and the opened card line still say them)', array( 'this group\'s own date', 'from its fish order' ), array( $own['source'], $batch['source'] ) );
check_same( '… and the short ones', array( 'own date', 'from its order' ), array( $own['source_short'] ?? '', $batch['source_short'] ?? '' ) );
check_same( 'no date: no source, no short source', array( '', '' ), array( Admin::sale_words( br_early( array( 'sale_ready_date' => null ) ) )['source'], Admin::sale_words( br_early( array( 'sale_ready_date' => null ) ) )['source_short'] ?? null ) );

/* ------------------------------------------------------------------ */
echo "3. A past-due line: the short head, the whole sentence on hover and on a tap\n";

$spa     = br_early( array( 'status' => 'in_qt', 'cleared_date' => null, 'stand_area' => 'spa', 'sale_ready_date' => '2026-12-20', 'sale_ready' => false ) );
$reasons = Past_Due::reasons( $spa, $today, '2026-11-28' );
$sh      = Admin::past_due_html( $reasons, false, true );
check_same( 'only the head shows: what is late and since when', array( 'Clean Room move was due 11-28-26 — still in the Spa' ), sn_visible( $sh ) );
check( '… still red (the red line\'s class), a button with the whole sentence as its title', false !== strpos( $sh, 'class="fh-cr-short fh-cr-pastdue"' ) && false !== strpos( $sh, 'title="Clean Room move was due 11-28-26 — still in the Spa. Move the fish to a Clean Room tank when they are ready; that records Finished QT."' ), $sh );
check( '… a tap opens what to do', 1 === preg_match( '/<span class="fh-cr-short__more" id="fh-cr-short-\d+" hidden>Move the fish to a Clean Room tank when they are ready; that records Finished QT\.<\/span>/', $sh ), $sh );
check( 'the block form (the Fish groups row) keeps its block class', false !== strpos( Admin::past_due_html( $reasons, true, true ), 'class="fh-cr-short fh-cr-pastdue fh-cr-pastdue--block"' ) );
check_same( 'the full form (product box) is exactly as before', '<span class="fh-cr-pastdue fh-cr-pastdue--block">Clean Room move was due 11-28-26 — still in the Spa. Move the fish to a Clean Room tank when they are ready; that records Finished QT.</span>', Admin::past_due_html( $reasons, true ) );
$sug = Past_Due::reasons( br_early( array( 'sale_ready_date' => null, 'sale_ready_suggested' => '2026-11-30' ) ), $today, '' );
check_same( 'the suggested day: "Ready to ship was due 11-30-26 (suggested)"', array( 'Ready to ship was due 11-30-26 (suggested)' ), sn_visible( Admin::past_due_html( $sug, false, true ) ) );
check( '… its title the whole sentence as Today says it', false !== strpos( Admin::past_due_html( $sug, false, true ), 'title="Ready to ship was due 11-30-26 (suggested) — set the real Ready to ship day."' ) );
check_same( 'a reason with no head (built elsewhere): its text, as before', '<span class="fh-cr-pastdue">x</span>', Admin::past_due_html( array( array( 'case' => 'finish', 'text' => 'x' ) ), false, true ) );
check_same( 'none: nothing', '', Admin::past_due_html( array(), true, true ) );

// The lists with room keep every word.
$tanks = array( array( 'number' => 521, 'occupants' => array( array_merge( $spa, array( 'id' => 41, 'past_due' => $reasons ) ) ) ) );
$lines = Past_Due::today_lines( $tanks );
check_same( 'the Today page line and its detail: unchanged', array( 'Action needed: Invented Early Goby, tank 112: Clean Room move was due 11-28-26 — still in the Spa', 'Move the fish to a Clean Room tank when they are ready; that records Finished QT.' ), array( $lines[0]['text'] ?? '', $lines[0]['detail'] ?? '' ) );
check_same( 'To do: the whole sentence', array( 'Clean Room move was due 11-28-26 — still in the Spa. Move the fish to a Clean Room tank when they are ready; that records Finished QT.' ), array_column( (array) ( Past_Due::todo_list( $tanks )['groups'][0]['reasons'] ?? array() ), 'text' ) );

/* ------------------------------------------------------------------ */
echo "4. On the real screens\n";

if ( ! function_exists( 'wp_nonce_field' ) ) {
	function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $echo = true ) {
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( wp_create_nonce( $action ) ) . '">';
	}
}

$store                           = new Fake_Store();
$store->buildings[6]['schedule'] = '14 Day CF';
$settings                        = Settings::get();
$protocols                       = Settings::protocols();
function sn_fresh() {
	Reserve_Shop::reset();
	Reserve_Shop::flush();
	Ship_Lines::flush();
}
function sn_place( Fake_Store $store, $from, $species, $day, $to = 0, $moved = '', $sale = '' ) {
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
	'early' => sn_place( $store, 621, 'Invented Early Tang', '2026-11-13', 221, '2026-11-20', '2026-11-30' ),
	'late'  => sn_place( $store, 521, 'Invented Late Goby', '2026-11-13', 0, '', '2026-12-20' ),
	'fine'  => sn_place( $store, 621, 'Invented Fine Cardinal', '2026-11-01', 221, '2026-11-17', '2026-12-10' ),
);
sn_fresh();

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
preg_match( '/<thead>.*?<\/thead>/s', $stays_html, $th );
preg_match_all( '/<th\s[^>]*>(.*?)<\/th>/s', $th[0] ?? '', $heads );
$ready_col = array_search( 'Ready to ship', array_map( 'trim', array_map( 'wp_strip_all_tags_sn', $heads[1] ) ), true );
$status_col = array_search( 'State', array_map( 'trim', array_map( 'wp_strip_all_tags_sn', $heads[1] ) ), true );
check( 'the Fish groups table has its Ready to ship and State columns', false !== $ready_col && false !== $status_col, implode( '|', $heads[1] ?? array() ) );
$early_cell = sn_cell( $row_of( $ids['early'] ), (int) $ready_col );
check_same( 'the early tang\'s Ready to ship cell: three short lines — the day, "own date", "early (your choice)"', array( '11-30-26', 'own date', 'early (your choice)' ), sn_visible( $early_cell ) );
check( '… "own date" carries the long form as its title', false !== strpos( $early_cell, 'title="this group&#039;s own date"' ) || false !== strpos( $early_cell, "title=\"this group's own date\"" ), $early_cell );
check( '… the note is the short grey button, the sentence behind it', false !== strpos( $early_cell, 'fh-cr-short__head' ) && false !== strpos( $early_cell, 'title="Ready to ship 11-30-26 is earlier than 28 days after Received (your choice)"' ) && false === strpos( $row_of( $ids['early'] ), 'fh-cr-pastdue' ) );
$fine_cell = sn_cell( $row_of( $ids['fine'] ), (int) $ready_col );
check_same( 'a group with nothing to say: the day and "own date"', array( '12-10-26', 'own date' ), sn_visible( $fine_cell ) );
$late_row  = $row_of( $ids['late'] );
$late_cell = sn_cell( $late_row, (int) $status_col );
check( 'the late goby\'s row: still marked, still ACTION NEEDED', 1 === preg_match( '/^<tr[^>]*class="[^"]*is-pastdue/', $late_row ) && false !== strpos( $late_cell, 'class="fh-cr-action"' ) );
check( '… its red line is the short head, the sentence as the title', in_array( 'Clean Room move was due 11-28-26 — still in the Spa', sn_visible( $late_cell ), true ) && false === strpos( implode( "\n", sn_visible( $late_cell ) ), 'Move the fish' ) && false !== strpos( $late_cell, 'title="Clean Room move was due 11-28-26 — still in the Spa. Move the fish to a Clean Room tank when they are ready; that records Finished QT."' ), implode( ' | ', sn_visible( $late_cell ) ) );
$ready_cells = array();
foreach ( $stays as $s ) {
	$ready_cells[ (int) $s['id'] ] = count( sn_visible( sn_cell( $row_of( (int) $s['id'] ), (int) $ready_col ) ) );
}
check( 'no row needs more than three lines in the Ready to ship column', max( $ready_cells ) <= 3, json_encode( $ready_cells ) );

// The Board.
sn_fresh();
$room       = $store->room( $today, $settings, $protocols );
$tanks      = $room['tanks'];
$todo       = $room['todo'];
$labels_url = 'https://example.test/labels';
$groups     = \FisHotel\Misc\Sections\Clean_Room\Layout::group( $store->buildings(), $tanks );
$totals     = Admin::totals( $tanks );
$doses      = \FisHotel\Misc\Sections\Clean_Room\Dose::board_doses( $store->latest_doses() );
$sizes      = \FisHotel\Misc\Sections\Clean_Room\Sizes::standard( $store, $settings )['sizes'];
$temp       = \FisHotel\Misc\Sections\Clean_Room\Admin_Temp::board( $store, $tanks, $protocols, $today );
$origins    = Admin::origins( $store, $tanks );
$tab        = 'board';
ob_start();
include FISHOTEL_MISC_PATH . 'includes/sections/clean-room/views/board.php';
$board = (string) ob_get_clean();
$at    = strpos( $board, '<span class="fh-cr-tank__number">521</span>' );
$hd    = false === $at ? 0 : strrpos( substr( $board, 0, $at ), '<div class="fh-cr-tank__head">' );
$card  = false === $at ? '' : substr( $board, strrpos( substr( $board, 0, (int) $hd ), '<div class="fh-cr-tank' ), 6000 );
preg_match( '/<span class="fh-cr-cardline__notes">(.*?)<div class="fh-cr-cardline__more"/s', $card, $nm );
check( 'the Board: tank 521 still marked, ACTION NEEDED beside the badge', 1 === preg_match( '/^<div class="fh-cr-tank[^"]*is-pastdue/', $card ) && false !== strpos( $card, 'class="fh-cr-action"' ) );
$nv = sn_visible( $nm[1] ?? '' );
check( '… under the fish, only the short head of the red line (then the sale words, as before)', 'Clean Room move was due 11-28-26 — still in the Spa' === ( $nv[0] ?? '' ) && false === strpos( implode( "\n", $nv ), 'Move the fish' ), implode( ' | ', $nv ) );
check( '… the whole sentence as its title and behind a tap', false !== strpos( $nm[1] ?? '', 'title="Clean Room move was due 11-28-26 — still in the Spa. Move the fish to a Clean Room tank when they are ready; that records Finished QT."' ) && false !== strpos( $nm[1] ?? '', 'hidden>Move the fish to a Clean Room tank when they are ready; that records Finished QT.</span>' ) );

// The phone app's Board and the phone's tank screen.
sn_fresh();
$app   = App_Board::collect( $store, $today );
$found = null;
foreach ( $app['areas'] as $area ) {
	foreach ( $area['systems'] as $sys ) {
		foreach ( $sys['tanks'] as $tank ) {
			if ( 521 === (int) $tank['number'] ) {
				$found = $tank;
			}
		}
	}
}
$pd = array_values( array_filter( (array) ( $found['lines'][0]['notes'] ?? array() ), static function ( $n ) { return 'pastdue' === $n['kind']; } ) );
check_same( 'the phone app\'s Board: the short head, still red ("bad"), the whole sentence beside it', array( 'Clean Room move was due 11-28-26 — still in the Spa', 'bad', 'Clean Room move was due 11-28-26 — still in the Spa. Move the fish to a Clean Room tank when they are ready; that records Finished QT.' ), array( $pd[0]['text'] ?? '', $pd[0]['tone'] ?? '', $pd[0]['full'] ?? '' ) );
check( '… the card still marked, ACTION NEEDED still on the line', ! empty( $found['pastDue'] ) && 'action needed' === ( $found['lines'][0]['action'] ?? '' ) );
if ( ! class_exists( Screens::class ) && file_exists( FISHOTEL_MISC_PATH . 'includes/sections/shop-app/class-screens.php' ) ) {
	require_once FISHOTEL_MISC_PATH . 'includes/sections/shop-app/class-screens.php';
}
$passed = Screens::board_for( array( 'areas' => array( array( 'systems' => array( array( 'tanks' => array( array( 'number' => 521, 'lines' => array( array( 'species' => 'x', 'notes' => $pd ) ) ) ) ) ) ) ) ), false, true );
check_same( '… and the app is sent it', 'Clean Room move was due 11-28-26 — still in the Spa. Move the fish to a Clean Room tank when they are ready; that records Finished QT.', $passed['areas'][0]['systems'][0]['tanks'][0]['lines'][0]['notes'][0]['full'] ?? '' );
sn_fresh();
$screen = Front_Desk::screen_from( $store, 521, $settings, $today );
$goby   = null;
foreach ( $screen['tank']['occupants'] as $o ) {
	if ( (int) $o['stayId'] === (int) $ids['late'] ) {
		$goby = $o;
	}
}
check_same( 'the phone\'s tank screen: the whole sentence, on its rows and on the group\'s own screen (a full-width phone screen, one tap from the Board), no short heads sent', array( array( 'Clean Room move was due 11-28-26 — still in the Spa. Move the fish to a Clean Room tank when they are ready; that records Finished QT.' ), null, 'action needed' ), array( $goby['pastDue'] ?? null, $goby['pastDueShort'] ?? null, $goby['actionLabel'] ?? null ) );
$fd_js = (string) file_get_contents( dirname( __DIR__ ) . '/js/front-desk.js' );
check( '… the tank screen\'s rows draw the whole sentence (actionNodes(o), never a short head)', 1 === preg_match( '/function occupantNode\(.*?\]\.concat\(actionNodes\(o\), \[/s', $fd_js ) && false === strpos( $fd_js, 'actionNodes(o, true)' ) && false === strpos( $fd_js, 'pastDueShort' ) );

/* ------------------------------------------------------------------ */
echo "5. The page: a tap or a key opens it, the look\n";

$js  = (string) file_get_contents( dirname( __DIR__ ) . '/js/clean-room-admin.js' );
$css = (string) file_get_contents( dirname( __DIR__ ) . '/css/clean-room-admin.css' );
check( 'the page opens and closes a short note on a click (a tap, Enter or Space on the button)', 1 === preg_match( "/\\\$\(document\)\.on\('click', '\.fh-cr-short__head'/", $js ) );
check( '… and a tap on it never opens or closes the Board\'s card line', false !== strpos( $js, ".closest('a, .fh-cr-cardline__more, .fh-cr-short')" ) );
check( 'the short label is drawn as words, not as a button (inherits the colour, no box), on one line', 1 === preg_match( '/\.fh-cr-short__head\s*\{[^}]*background:\s*none[^}]*\}/s', $css ) && 1 === preg_match( '/\.fh-cr-short__head\s*\{[^}]*color:\s*inherit[^}]*\}/s', $css ) && 1 === preg_match( '/\.fh-cr-short__head\s*\{[^}]*white-space:\s*nowrap[^}]*\}/s', $css ) );
check( '… with a visible focus ring for the keyboard', 1 === preg_match( '/\.fh-cr-short__head:focus-visible\s*\{[^}]*outline/s', $css ) );
check( 'the rest of a short note stays hidden until opened: [hidden] beats its display: block (else every sentence shows and the rows are tall again)', 1 === preg_match( '/\.fh-cr-short__more\[hidden\]\s*\{\s*display:\s*none\s*;?\s*\}/', $css ) && strpos( $css, '.fh-cr-short__more[hidden]' ) > strpos( $css, '.fh-cr-short__more {' ) );
check( 'the date\'s source on one line', 1 === preg_match( '/\.fh-cr-nowrap\s*\{[^}]*white-space:\s*nowrap/s', $css ) );

fh_finish();
