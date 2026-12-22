<?php
/**
 * The desk To do's copper reading box (0.46.39.1): open on a day a reading
 * is owed, folded on every other day.
 *
 * The owner: "on days I have to take a reading show the box, on days I
 * dont, show the text that has a drop down or whatever when you click on
 * it" — an open box on a day with no test reads as "it needs a reading".
 *
 * A reading is owed today in a water when its list holds a copper test
 * today (ticked or not), its copper chip is raised, or an open red line of
 * that water is about copper (a missed copper test or copper dose, or "QT
 * has not started"), or an open dose to a level says "test first" (day 1,
 * the copper that starts the QT, not dosed yet). Then the box is open, as
 * before. On every other day
 * the same form sits in a closed <details> whose summary is "Log a copper
 * reading", with one quiet line "No copper test is due today."; after a
 * reading logged from it the answer kept across the reload is shown and
 * that one details is open.
 *
 * The schedule is the owner's row: Copper test, Day 2, Every 4, Until 15
 * (test days 2, 6, 10, 14). Every day is built from today (the desk writes
 * a reading with the real clock), every fish invented.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/todo-reading-fold-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Admin_Temp;
use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

// What WordPress has and the stubs do not: enough to draw the tab here (as todo-dose-test.php).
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
foreach ( array( 'selected', 'checked', 'disabled' ) as $fh_word ) {
	if ( ! function_exists( $fh_word ) ) {
		eval( 'function ' . $fh_word . '( $a, $b = true, $echo = true ) { $o = (string) $a === (string) $b ? " ' . $fh_word . '=\"' . $fh_word . '\"" : ""; if ( $echo ) { echo $o; } return $o; }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- three one-line template stubs.
	}
}

$today = Replay::date_in_zone( time(), wp_timezone() ); // The desk stamps a reading with the real clock.

update_option( Store::DB_VERSION_OPTION, Store::DB_VERSION );
update_option( Missed::OPTION, array( 'since' => Replay::add_days( $today, -40 ) ) );
$GLOBALS['fh_user_caps'][ Clean_Room::CAPABILITY ] = array( 8 );
$GLOBALS['fh_current_user']                        = 8;

// The owner's schedule: Feed, copper to 2.0 on the QT start day, Copper test Day 2, Every 4, Until 15.
Settings::save_protocols(
	array(
		'default'   => 'Fold test',
		'templates' => array(
			'Fold test' => array(
				Protocol::feed_step(),
				Protocol::step( 'Copper Power to 2.0', 'dose', 1, 0, null, 'spa', 'bring copper to 2.0' ),
				Protocol::step( 'Copper test', 'test', 2, 4, 15, 'spa', 'hold at 2.25 or higher' ),
			),
		),
	)
);
$settings = Settings::get();

/**
 * Building 500 with one group (tank 521) on day $day today. The copper dose
 * is logged on its QT start day unless $no_start (each row typed on its own day); a reading on every test
 * day before today except the days in $skip; a reading today when $today_reading.
 */
function world( $day, array $skip = array(), $no_start = false, $today_reading = false ) {
	global $today, $settings;
	$opt = get_option( Missed::OPTION );
	if ( is_array( $opt ) ) {
		unset( $opt['plans'], $opt['bodies'] ); // A new store is another shop.
		update_option( Missed::OPTION, $opt );
	}
	$st    = new Fake_Store();
	$tank  = $st->tank_by_number( 521 );
	$bid   = (int) $tank['building_id'];
	$start = Replay::add_days( $today, 1 - (int) $day );
	Missed::note_plans( $st, Replay::add_days( $start, -1 ), Settings::protocols() ); // The schedule as it was before the fish came (a Settings save writes this log).
	$st->clock = Store::site_noon_utc( $start ); // Typed in on its QT start day (a group typed later is judged from that day only).
	$id    = $st->create_stay( array( 'species' => 'Test Fold Tang', 'checkin_date' => $start, 'tank_id' => (int) $tank['id'], 'source' => 'qr' ) );
	$st->record_event( $id, array( 'type' => 'arrival', 'qty' => 2, 'to_tank_id' => (int) $tank['id'], 'event_at' => Store::site_noon_utc( $start ) ), $start, $settings );
	$st->clock = null;
	if ( ! $no_start ) {
		$st->log_building( $bid, array( 'kind' => 'dose', 'value' => 34, 'note' => Protocol::dose_text( 'copper', 34, 'ml' ), 'logged_at' => Store::site_noon_utc( $start ), 'created_at' => Store::site_noon_utc( $start ), 'actor_id' => 8, 'source' => 'qr' ) );
	}
	for ( $n = 2; $n < (int) $day; $n += 4 ) {
		if ( ! in_array( $n, $skip, true ) ) {
			$st->log_building( $bid, array( 'kind' => 'copper', 'value' => 2.4, 'logged_at' => Store::site_noon_utc( Replay::add_days( $start, $n - 1 ) ), 'created_at' => Store::site_noon_utc( Replay::add_days( $start, $n - 1 ) ), 'actor_id' => 8, 'source' => 'qr' ) );
		}
	}
	if ( $today_reading ) {
		$st->log_building( $bid, array( 'kind' => 'copper', 'value' => 2.4, 'logged_at' => gmdate( 'Y-m-d H:i:s' ), 'actor_id' => 8, 'source' => 'qr' ) );
	}
	return array( $st, $bid );
}

/** The To do tab as the desk draws it. */
function desk_page( Fake_Store $st ) {
	global $today, $settings;
	ob_start();
	Admin_Temp::render_todo(
		array(
			'store'        => $st,
			'settings'     => $settings,
			'today'        => $today,
			'tables_ok'    => true,
			'can_settings' => true,
		)
	);
	return (string) ob_get_clean();
}

/** What the page shows about Building $bid's reading box. */
function box( $html, $bid ) {
	$dom = new DOMDocument();
	libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="utf-8"?>' . $html );
	libxml_clear_errors();
	$xp   = new DOMXPath( $dom );
	$sec  = '//section[contains(@class,"fh-cr-todo-block")][.//form[@data-building="' . (int) $bid . '"]]';
	$form = $xp->query( $sec . '//form[contains(@class,"fh-cr-reading")]' );
	$det  = $xp->query( $sec . '//details[contains(@class,"fh-cr-reading-fold")]' );
	$out  = array(
		'forms'    => $form->length,
		'folded'   => $det->length,
		'open'     => $det->length ? $det->item( 0 )->hasAttribute( 'open' ) : null,
		'summary'  => $det->length ? trim( (string) $xp->query( './summary', $det->item( 0 ) )->item( 0 )->textContent ) : '',
		'in_fold'  => $det->length ? $xp->query( './/form[contains(@class,"fh-cr-reading")]', $det->item( 0 ) )->length : 0,
		'none'     => $det->length ? trim( (string) $xp->query( './/*[contains(@class,"fh-cr-reading-fold__none")]', $det->item( 0 ) )->item( 0 )->textContent ) : '',
		'kept'     => $xp->query( $sec . '//div[contains(@class,"fh-cr-said-kept")]' )->length,
		'input'    => $form->length ? $xp->query( './/input[contains(@class,"fh-cr-reading__value")]', $form->item( 0 ) )->item( 0 )->getAttribute( 'id' ) : '',
		'last'     => $form->length ? $xp->query( './/*[contains(@class,"fh-cr-reading__last")]', $form->item( 0 ) )->length : 0,
		'red'      => $xp->query( '//section[@id="fh-missed"]//li[contains(@class,"fh-cr-missed__item")]' )->length,
		'red_text' => '',
	);
	foreach ( $xp->query( '//section[@id="fh-missed"]//li[contains(@class,"fh-cr-missed__item")]' ) as $li ) {
		$out['red_text'] .= trim( (string) $li->firstChild->textContent ) . ' | ';
	}
	return $out;
}

/** The block of Building $bid in the desk's list (with its items and flag). */
function block_of( Fake_Store $st, $bid ) {
	global $today, $settings;
	$room = $st->room( $today, $settings, Settings::protocols() );
	foreach ( (array) $room['todo']['blocks'] as $block ) {
		if ( 'system' === $block['type'] && (int) $block['building_id'] === (int) $bid ) {
			return array( $block, (array) ( $room['todo']['missed'] ?? array() ) );
		}
	}
	return array( null, array() );
}

/* ------------------------------------------------------------------ */
echo "1. Test days (2, 6, 10, 14): the box open, as before\n";

foreach ( array( 2, 6, 10, 14 ) as $day ) {
	list( $st, $bid ) = world( $day );
	$b = box( desk_page( $st ), $bid );
	check( "day $day: one reading form, open, no fold", 1 === $b['forms'] && 0 === $b['folded'] && 1 === $b['last'] && 'fh-cr-reading-b' . $bid === $b['input'], json_encode( $b ) );
}
list( $st, $bid ) = world( 6, array(), false, true );
list( $blk )      = block_of( $st, $bid );
$b                = box( desk_page( $st ), $bid );
$tick             = null;
foreach ( (array) $blk['items'] as $item ) {
	if ( 'Copper test' === $item['label'] ) {
		$tick = ! empty( $item['done'] );
	}
}
check( 'day 6 with today\'s reading: the Copper test line ticked by it, the box still open', true === $tick && 1 === $b['forms'] && 0 === $b['folded'], json_encode( $b ) );

echo "2. Every other day: the same form behind \"Log a copper reading\", closed\n";

foreach ( array( 1, 3, 4, 5, 7, 9, 11, 13, 15 ) as $day ) {
	list( $st, $bid ) = world( $day );
	$b = box( desk_page( $st ), $bid );
	check( "day $day: one form, inside a closed details", 1 === $b['forms'] && 1 === $b['folded'] && false === $b['open'] && 1 === $b['in_fold'], json_encode( $b ) );
	check( "day $day: the summary and the quiet line; the form as it was (id, last reading); nothing red", 'Log a copper reading' === $b['summary'] && 'No copper test is due today.' === $b['none'] && 'fh-cr-reading-b' . $bid === $b['input'] && 1 === $b['last'] && 0 === $b['red'] && 0 === $b['kept'], json_encode( $b ) );
}

echo "3. An off day with something open about copper: the box open\n";

// Day 7, the day 6 reading never logged: a red "No copper reading on …" line of Building 500.
list( $st, $bid ) = world( 7, array( 6 ) );
$b                = box( desk_page( $st ), $bid );
check( 'day 7, day 6 test missed: a red copper line, and the box open', $b['red'] > 0 && false !== strpos( $b['red_text'], 'No copper reading on ' . \FisHotel\Misc\Dates::us( Replay::add_days( $today, -1 ) ) ) && 1 === $b['forms'] && 0 === $b['folded'], json_encode( $b ) );

// Day 3 with no copper on the QT start day: "QT has not started" — the hold.
list( $st, $bid ) = world( 3, array(), true );
list( $blk )      = block_of( $st, $bid );
$b                = box( desk_page( $st ), $bid );
check( 'day 3, no copper on the QT start day: the hold, and the box open', ! empty( $blk['held']['text'] ) && false !== strpos( $b['red_text'], 'QT has not started' ) && 1 === $b['forms'] && 0 === $b['folded'], json_encode( $b ) );

// Day 1, the QT start day, copper not dosed yet: "Copper Power to 2.0" says "test first" and "Log this dose" needs today's reading.
list( $st, $bid ) = world( 1, array(), true );
$b                = box( desk_page( $st ), $bid );
check( 'day 1, the copper dose to 2.0 still open ("test first"): the box open', 1 === $b['forms'] && 0 === $b['folded'], json_encode( $b ) );
list( $st, $bid ) = world( 1 );
$b                = box( desk_page( $st ), $bid );
check( 'day 1, the copper dose logged: the box folded again', 1 === $b['forms'] && 1 === $b['folded'] && false === $b['open'], json_encode( $b ) );

echo "4. The rule itself (Admin_Temp::reading_owed)\n";

list( $st, $bid ) = world( 3 );
list( $blk, $mi ) = block_of( $st, $bid );
check( 'an off day, nothing open: not owed', false === Admin_Temp::reading_owed( $blk, $mi ) && empty( $blk['flag'] ) );
check( 'the same block with its copper chip raised: owed', true === Admin_Temp::reading_owed( array_merge( $blk, array( 'flag' => array( 'where' => 'Building 500', 'low' => false, 'due' => true, 'overdue' => true ) ) ), $mi ) );
check( 'the same block with the hold: owed', true === Admin_Temp::reading_owed( array_merge( $blk, array( 'held' => array( 'text' => 'QT not started (no copper yet): Test Fold Tang.', 'stay_ids' => array( 1 ) ) ) ), $mi ) );
foreach ( array( 'copper_test', 'copper_step', 'copper_start' ) as $kind ) {
	check( "an open $kind line of this water: owed", true === Admin_Temp::reading_owed( $blk, array( 'items' => array( array( 'water' => 'b' . $bid, 'kind' => $kind ) ) ) ) );
}
check( 'an open copper line of ANOTHER water: not owed', false === Admin_Temp::reading_owed( $blk, array( 'items' => array( array( 'water' => 'b' . ( $bid + 1 ), 'kind' => 'copper_test' ) ) ) ) );
check( 'an open line of this water about something else (a missed step): not owed', false === Admin_Temp::reading_owed( $blk, array( 'items' => array( array( 'water' => 'b' . $bid, 'kind' => 'step' ) ) ) ) );
check( 'a temporary tank\'s block is its setup\'s water ("s<setup id>")', true === Admin_Temp::reading_owed( array( 'type' => 'temp', 'setup_id' => 4, 'items' => array() ), array( 'items' => array( array( 'water' => 's4', 'kind' => 'copper_test' ) ) ) ) && false === Admin_Temp::reading_owed( array( 'type' => 'temp', 'setup_id' => 4, 'items' => array() ), array( 'items' => array( array( 'water' => 'b4', 'kind' => 'copper_test' ) ) ) ) );
$fh_dose = array( 'label' => 'Copper Power to 2.0', 'kind' => 'dose', 'done' => false, 'level' => array( 'state' => 'test_first', 'words' => 'test first' ) );
check( 'an open dose to a level that says "test first": owed', true === Admin_Temp::reading_owed( array_merge( $blk, array( 'items' => array( $fh_dose ) ) ), $mi ) );
check( 'an open dose to a level dosed since the reading ("test again"): owed', true === Admin_Temp::reading_owed( array_merge( $blk, array( 'items' => array( array_merge( $fh_dose, array( 'level' => array( 'state' => 'dosed' ) ) ) ) ) ), $mi ) );
check( 'the same dose line done, or already read today ("add …"): not owed', false === Admin_Temp::reading_owed( array_merge( $blk, array( 'items' => array( array_merge( $fh_dose, array( 'done' => true ) ), array_merge( $fh_dose, array( 'level' => array( 'state' => 'add' ) ) ) ) ) ), $mi ) );
list( $st6, $bid6 ) = world( 6 );
list( $blk6, $mi6 ) = block_of( $st6, $bid6 );
check( 'a test day: owed (its block holds the Copper test line; its chip is raised, no reading yet today)', true === Admin_Temp::reading_owed( $blk6, $mi6 ) && ! empty( $blk6['flag'] ) );

echo "5. A reading logged from the folded box: the answer kept, the box open on that load\n";

list( $st, $bid ) = world( 5 );
$res              = Admin_Temp::request( $st, array( 'nonce' => wp_create_nonce( Admin::NONCE_AJAX ), 'act' => 'todo_reading', 'scope' => 'system', 'building' => $bid, 'value' => '2.3' ), $today, $settings );
check( 'the reading is logged', ! empty( $res['ok'] ), json_encode( $res ) );
$b = box( desk_page( $st ), $bid );
check( 'after the reload: still folded (no test today), the details OPEN, the answer beside it', 1 === $b['folded'] && true === $b['open'] && 1 === $b['kept'] && 1 === $b['forms'], json_encode( $b ) );
$b = box( desk_page( $st ), $bid );
check( 'drawn once more: closed again, no answer', 1 === $b['folded'] && false === $b['open'] && 0 === $b['kept'], json_encode( $b ) );

echo "6. The page's words and its script\n";

$view = (string) file_get_contents( dirname( __DIR__ ) . '/views/todo.php' );
$css  = (string) file_get_contents( dirname( __DIR__ ) . '/css/temp-tanks-admin.css' );
$js   = (string) file_get_contents( dirname( __DIR__ ) . '/js/temp-tanks-admin.js' );
check( 'the script answers a submit of any .fh-cr-reading on the page (inside a details too)', false !== strpos( $js, "\$(document).on('submit', '.fh-cr-reading'" ) );
check( 'the summary is styled quiet and link-like, with a focus ring for the keyboard', false !== strpos( $css, '.fh-cr-reading-fold > summary' ) && false !== strpos( $css, '.fh-cr-reading-fold > summary:focus-visible' ) );
check( 'the view: the fold, its summary and its quiet line', false !== strpos( $view, 'fh-cr-reading-fold' ) && false !== strpos( $view, 'Log a copper reading' ) && false !== strpos( $view, 'No copper test is due today.' ) );

fh_finish();
