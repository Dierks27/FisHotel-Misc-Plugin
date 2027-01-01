<?php
/**
 * ACTION NEEDED said once per water (0.46.45, Past_Due::todo_list()'s
 * `entries`, today_lines()): a building one day past its move to the Clean
 * Room is ONE line on the Today page and one entry on Systems' To do tab —
 * "Building 600 is due to be moved to the Clean Room (since 12-30-26)" —,
 * never one per fish group.
 *
 *  1. 59 groups in two buildings: two lines; the words, the count, the link.
 *  2. The link: the Fish groups tab shows exactly those groups, with a tick
 *     that names the building and one that names the case; the tick boxes.
 *  3. The To do tab: closed "show the N fish groups", each group's own link.
 *  4. One, two and five days late; it shrinks and goes as groups are moved.
 *  5. One group alone; mixed days; fish that came later in the same water.
 *  6. A temporary tank: its own water, its own name.
 *  7. Every other case; a group with two cases counts in both; nobody lost.
 *  8. The cap, the 160 cut, the order, the whole way to the Today page.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/past-due-grouped-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/fake-shop-orders.php';
require_once FISHOTEL_MISC_PATH . 'includes/sections/today/class-model.php';

use FisHotel\Misc\Dates;
use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Admin_Temp;
use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Past_Due;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Temp_Tanks;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;
use FisHotel\Misc\Sections\Today\Model;

foreach ( array( 'esc_html_e', 'esc_attr_e' ) as $fh_fn ) {
	if ( ! function_exists( $fh_fn ) ) {
		eval( 'function ' . $fh_fn . '( $t, $d = null ) { echo esc_html( $t ); }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- a test stand-in.
	}
}
if ( ! function_exists( 'esc_textarea' ) ) {
	function esc_textarea( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}
foreach ( array( 'selected', 'checked', 'disabled' ) as $fh_fn ) {
	if ( ! function_exists( $fh_fn ) ) {
		eval( 'function ' . $fh_fn . '( $a, $b = true, $e = true ) { $o = (string) $a === (string) $b ? " ' . $fh_fn . '=\"' . $fh_fn . '\"" : ""; if ( $e ) { echo $o; } return $o; }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- a test stand-in.
	}
}
if ( ! function_exists( 'wp_nonce_field' ) ) {
	function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $echo = true ) {
		echo '<input type="hidden" name="' . esc_attr( $name ) . '">';
	}
}

$settings  = Settings::get();
$protocols = Settings::protocols();

/** Every screen of this test is drawn on $day (the clock the code reads is set with it). */
function pg_day( $day ) {
	global $today;
	$today             = $day;
	$GLOBALS['fh_now'] = $day . ' 15:00:00';
}
/** A group received into a tank on $day. */
function pg_place( Fake_Store $store, $tank_number, $species, $day, $sale = '' ) {
	global $today, $settings;
	$tank = (int) $store->tank_by_number( $tank_number )['id'];
	$id   = $store->create_stay( array( 'species' => $species, 'checkin_date' => $day, 'tank_id' => $tank, 'source' => 'manual' ) );
	$store->record_event( $id, array( 'type' => 'arrival', 'qty' => 2, 'to_tank_id' => $tank, 'event_at' => Store::site_noon_utc( $day ) ), $today, $settings );
	if ( '' !== $sale ) {
		$store->record_event( $id, array( 'type' => 'note', 'note' => Replay::NOTE_SALE_READY . $sale, 'event_at' => Store::site_noon_utc( $day ) ), $today, $settings );
	}
	return $id;
}
/** Moved to a Clean Room tank on $day. */
function pg_move( Fake_Store $store, $id, $to, $day ) {
	global $today, $settings;
	$from = (int) $store->stay( $id, $today, $settings )['tank_id'];
	$store->record_event( $id, array( 'type' => 'move', 'from_tank_id' => $from, 'to_tank_id' => (int) $store->tank_by_number( $to )['id'], 'event_at' => Store::site_noon_utc( $day ) ), $today, $settings );
}
function pg_tanks( Fake_Store $store ) {
	global $today, $settings, $protocols;
	return $store->room( $today, $settings, $protocols )['tanks'];
}
/** The past-due lines of today. */
function pg_lines( Fake_Store $store ) {
	return Past_Due::today_lines( pg_tanks( $store ) );
}
/** The groups the Fish groups tab shows for a line's address. */
function pg_shown( Fake_Store $store, $url ) {
	global $today, $settings;
	parse_str( (string) parse_url( (string) $url, PHP_URL_QUERY ), $query );
	$ids = array_map( 'intval', array_column( Admin::stays_tab_rows( $store, Admin::filters_from_request( $query ), $today, $settings ), 'id' ) );
	sort( $ids );
	return $ids;
}
/** A group as the room hands it over, with the reasons given: [ case => day ]. */
function pg_stay( $id, $tank, array $reasons, array $more = array() ) {
	$out = array();
	foreach ( $reasons as $case => $due ) {
		$out[] = array( 'case' => $case, 'due' => $due, 'head' => 'head ' . $case, 'todo' => 'todo ' . $case, 'text' => 'text ' . $case );
	}
	return array_merge( array( 'id' => $id, 'species' => 'Test Goby ' . $id, 'qty_live' => 2, 'tank_number' => $tank, 'past_due' => $out ), $more );
}
/** A tank of the room. */
function pg_tank( $number, array $stays, $building = 6, array $more = array() ) {
	return array_merge( array( 'number' => $number, 'building_id' => $building, 'building' => array( 'id' => $building, 'number' => $building * 100, 'name' => '', 'area' => 'spa' ), 'occupants' => $stays ), $more );
}
/** A temporary tank of the room. */
function pg_temp( $number, $name, array $stays ) {
	return pg_tank( $number, $stays, 7, array( 'own_water' => true, 'building' => array( 'id' => 7, 'number' => 900, 'name' => 'Temporary', 'area' => 'temp', 'own_water' => true ), 'setup' => array( 'id' => 3, 'name' => $name, 'kind' => 'quarantine' ) ) );
}

/* ------------------------------------------------------------------ */
echo "1. 59 groups in two buildings, one day past the move: two lines\n";

pg_day( '2026-12-31' );
$store = new Fake_Store();
$b500  = (int) $store->tank_by_number( 521 )['building_id'];
$b600  = (int) $store->tank_by_number( 621 )['building_id'];
$five  = array();
$six   = array();
for ( $i = 1; $i <= 47; $i++ ) {
	$five[] = pg_place( $store, array( 521, 522, 523, 511 )[ $i % 4 ], 'Test Goby ' . $i, '2026-12-15', '2027-01-12' );
}
for ( $i = 1; $i <= 12; $i++ ) {
	$six[] = pg_place( $store, array( 621, 611 )[ $i % 2 ], 'Test Bass ' . $i, '2026-12-15', '2027-01-12' );
}
$lines = pg_lines( $store );
check_same(
	'exactly two lines, one per building, red, under Fish room',
	array(
		array( 'clean-room-pastdue-b' . $b500 . '-finish', 'fish-room', 'bad', 'Building 500 is due to be moved to the Clean Room (since 12-30-26)', '47 fish groups in 4 tanks are still in the Spa. Moving them to Clean Room tanks records Finished QT.', 47, 0 ),
		array( 'clean-room-pastdue-b' . $b600 . '-finish', 'fish-room', 'bad', 'Building 600 is due to be moved to the Clean Room (since 12-30-26)', '12 fish groups in 2 tanks are still in the Spa. Moving them to Clean Room tanks records Finished QT.', 12, 0 ),
	),
	array_map( static function ( $l ) { return array( $l['key'], $l['group'], $l['tone'], $l['text'], $l['detail'], $l['count'], $l['tank'] ); }, $lines )
);
$list = Past_Due::todo_list( pg_tanks( $store ) );
check_same( 'the counters and the rule are as they were: 59 groups past due', array( 59, 59 ), array( count( $list['groups'] ), Admin::totals( pg_tanks( $store ) )['past_due'] ) );
check_same( 'named by a building\'s own name when it has one', 'Main Spa is due to be moved to the Clean Room (since 12-30-26)', ( static function () use ( $store, $b600 ) {
	$tanks = pg_tanks( $store );
	foreach ( $tanks as $i => $tank ) {
		if ( $b600 === (int) $tank['building_id'] ) {
			$tanks[ $i ]['building']['name'] = 'Main Spa';
		}
	}
	return Past_Due::today_lines( $tanks )[1]['text'];
} )() );

/* ------------------------------------------------------------------ */
echo "2. The link: exactly those groups on the Fish groups tab\n";

check_same( 'building 600\'s line: its twelve groups', $six, pg_shown( $store, $lines[1]['url'] ) );
check_same( 'building 500\'s line: its forty-seven', $five, pg_shown( $store, $lines[0]['url'] ) );
check( '… through ?building= and the case, in wp-admin', false !== strpos( $lines[1]['url'], 'tab=stays&building=' . $b600 . '&past_due=finish' ), $lines[1]['url'] );
$f = static function ( array $request ) {
	$out = Admin::filters_from_request( $request );
	return array( $out['building_id'], $out['past_due'] );
};
check_same( 'the request, sanitised: a whole number and a known word, else nothing', array( array( 6, 'finish' ), array( 6, 'ready_spa' ), array( 6, 'finish_after_ready' ), array( 6, 'promised' ), array( 0, '' ), array( 0, '' ), array( 0, 'all' ) ), array( $f( array( 'building' => '6', 'past_due' => 'finish' ) ), $f( array( 'building' => '6<script>', 'past_due' => 'ready_spa' ) ), $f( array( 'building' => '6', 'past_due' => 'finish_after_ready' ) ), $f( array( 'building' => '6', 'past_due' => 'promised' ) ), $f( array( 'building' => 'x', 'past_due' => 'early' ) ), $f( array( 'building' => array( '6' ), 'past_due' => array( 'finish' ) ) ), $f( array( 'past_due' => '1' ) ) ) );
check_same( 'a building nobody has: no group, never every group', array(), pg_shown( $store, 'https://example.test/?building=999' ) );
check_same( 'the building alone: all its groups', $six, pg_shown( $store, 'https://example.test/?building=' . $b600 ) );

/** The Fish groups tab as render() draws it for a request. */
function pg_stays_html( Fake_Store $store, array $request ) {
	global $today, $settings;
	$filters        = Admin::filters_from_request( $request );
	$stays          = Admin::stays_tab_rows( $store, $filters, $today, $settings );
	$building_name  = $filters['building_id'] > 0 ? Admin::building_name( $store, $filters['building_id'] ) : '';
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
	return (string) ob_get_clean();
}
$html = pg_stays_html( $store, array( 'building' => (string) $b600, 'past_due' => 'finish' ) );
check( 'the page says what it is filtered to, each a tick to clear', 1 === preg_match( '/<input type="checkbox" name="building" value="' . $b600 . '" checked>\s*<span>Building 600 only<\/span>/', $html ) && 1 === preg_match( '/<input type="checkbox" name="past_due" value="finish"\s+checked[^>]*>\s*<span>Past due: Clean Room move<\/span>/', $html ) );
check_same( 'the bulk tick boxes: one per group shown, and "Tick all shown"', array( 12, true ), array( substr_count( $html, 'class="fh-cr-tick__box"' ), false !== strpos( $html, 'fh-cr-bulk__all' ) ) );
/** The sentence above the table, as text. */
function pg_count_line( $html ) {
	return preg_match( '/<p class="fh-cr-count">(.*?)<\/p>/s', $html, $m ) ? trim( preg_replace( '/\s+/', ' ', strip_tags( $m[1] ) ) ) : '';
}
check_same( 'the sentence above the table says the building and the case, and how to see every group again', array( '12 groups due to be moved to the Clean Room · earliest Received first · Building 600 only · show every building', 1 ), array( pg_count_line( $html ), substr_count( $html, '<a href="' . esc_url( Admin::page_url( 'stays' ) ) . '">show every building</a>' ) ) );
check( '… and how they are moved: the tick boxes do not do it', 1 === preg_match( '/<p class="fh-cr-count fh-cr-count--how">\s*To move them: press a tank number in the list, then Move, then the fish or “All fish in this tank”\. The tick boxes only set the Ready to ship day\./', $html ) );
$html = pg_stays_html( $store, array( 'building' => (string) $b600 ) );
check_same( '… the building alone', array( '12 groups in the tanks · earliest Received first · Building 600 only · show every building', false ), array( pg_count_line( $html ), strpos( $html, 'fh-cr-count--how' ) ) );
check_same( '… a tank, as before', '6 groups due to be moved to the Clean Room · earliest Received first · tank 611 only · show every tank', pg_count_line( pg_stays_html( $store, array( 'tank' => '611', 'past_due' => 'finish' ) ) ) );
$said = array();
foreach ( Past_Due::FILTERS_LINE as $case ) {
	$said[] = Admin::groups_count_text( array( 'past_due' => $case ), 1 );
	$said[] = Admin::groups_count_text( array( 'past_due' => $case ), 2 );
}
check_same(
	'every case a line links with has its own sentence, for one and for more',
	array(
		'1 group due to be moved to the Clean Room · earliest Received first',
		'2 groups due to be moved to the Clean Room · earliest Received first',
		'1 group whose Clean Room move is after its Ready to ship day · earliest Received first',
		'2 groups whose Clean Room move is after their Ready to ship day · earliest Received first',
		'1 group that has reached its Ready to ship day, still in the Spa · earliest Received first',
		'2 groups that have reached their Ready to ship day, still in the Spa · earliest Received first',
		'1 group with no Ready to ship day, a customer waits · earliest Received first',
		'2 groups with no Ready to ship day, customers wait · earliest Received first',
	),
	$said
);
check( 'the page itself hands the building\'s name to the tick and the sentence', 1 === preg_match( '/\$building_name\s*=\s*\$filters\[\'building_id\'\] > 0 \? self::building_name\( \$store, \$filters\[\'building_id\'\] \) : \'\';/', (string) file_get_contents( dirname( __DIR__ ) . '/class-admin.php' ) ) );
$html = pg_stays_html( $store, array() );
check( 'with no filter: no building tick, the past-due tick empty and as before', false === strpos( $html, 'name="building"' ) && 1 === preg_match( '/<input type="checkbox" name="past_due" value="1"\s*>\s*<span>Past due \(action needed\)<\/span>/', $html ) );
$html = pg_stays_html( $store, array( 'building' => '999' ) );
check( 'a building nobody has: the tick is still there to clear', false !== strpos( $html, '<span>One building only</span>' ) );

/* ------------------------------------------------------------------ */
echo "3. Systems' To do tab: the same two, their groups folded\n";

function pg_todo_html( Fake_Store $store ) {
	global $today, $settings, $protocols;
	$room         = $store->room( $today, $settings, $protocols );
	$list         = Front_Desk::todo_screen( $room['todo'] );
	$past_due     = Past_Due::todo_list( $room['tanks'] );
	$tab          = Admin_Temp::TAB;
	$can_settings = false;
	$tables_ok    = true;
	$flash        = '';
	ob_start();
	include FISHOTEL_MISC_PATH . 'includes/sections/clean-room/views/todo.php';
	$html = (string) ob_get_clean();
	return preg_match( '/<section class="fh-cr-pastdue-list".*?<\/section>/s', $html, $m ) ? $m[0] : '';
}
$card = pg_todo_html( $store );
check_same( 'two entries, each with a closed fold', array( 2, 2, 0 ), array( preg_match_all( '/is due to be moved to the Clean Room \(since 12-30-26\)/', $card ), substr_count( $card, '<details class="fh-cr-pastdue-fold">' ), substr_count( $card, ' open' ) ) );
check( '… "show the 47 fish groups", "show the 12 fish groups"', false !== strpos( $card, '<summary>show the 47 fish groups</summary>' ) && false !== strpos( $card, '<summary>show the 12 fish groups</summary>' ) );
$linked = 0;
foreach ( array_merge( $five, $six ) as $id ) {
	$linked += false !== strpos( $card, '#fh-cr-stay-' . $id . '"' ) ? 1 : 0;
}
check_same( '… each of the 59 groups in it, linked to its row', 59, $linked );
check( '… its name and its tank; the day only when they differ', 1 === preg_match( '/>Test Bass 1 · tank 611<\/a>/', $card ) );

/* ------------------------------------------------------------------ */
echo "4. It stays until the last fish is moved, and shrinks as they are\n";

pg_day( '2026-12-30' );
check_same( 'on the planned day itself: nothing past due yet (the move is one of the day\'s things to do)', array( array(), '' ), array( pg_lines( $store ), pg_todo_html( $store ) ) );
foreach ( array( '2026-12-31' => 'one day', '2027-01-01' => 'two days', '2027-01-04' => 'five days' ) as $day => $late ) {
	pg_day( $day );
	check_same( $late . ' late: on Today and on To do, the same words, "since 12-30-26"', array( 2, true, true ), array( count( pg_lines( $store ) ), false !== strpos( pg_todo_html( $store ), 'Building 500 is due to be moved to the Clean Room (since 12-30-26)' ), false !== strpos( pg_todo_html( $store ), 'Building 600 is due to be moved to the Clean Room (since 12-30-26)' ) ) );
}
pg_day( '2026-12-31' );
foreach ( array_slice( $six, 0, 7 ) as $id ) {
	pg_move( $store, $id, 221, $today );
}
$lines = pg_lines( $store );
check_same( 'seven of building 600\'s twelve moved: five are left, building 500 is as it was', array( array( 47, 5 ), '5 fish groups in 2 tanks are still in the Spa. Moving them to Clean Room tanks records Finished QT.' ), array( array_column( $lines, 'count' ), $lines[1]['detail'] ) );
check( '… and To do shows five', false !== strpos( pg_todo_html( $store ), 'show the 5 fish groups' ) );
foreach ( array_slice( $six, 7, 4 ) as $id ) {
	pg_move( $store, $id, 221, $today );
}
$last  = $six[11];
$lines = pg_lines( $store );
check_same( 'one group left: its own line, naming the fish and its tank', array( 'clean-room-pastdue-' . $last, 'Action needed: Test Bass 12, tank 621: Clean Room move was due 12-30-26 — still in the Spa', 621 ), array( $lines[1]['key'], $lines[1]['text'], $lines[1]['tank'] ) );
$card = pg_todo_html( $store );
check( '… on To do as one group always was, no fold for it', 1 === preg_match( '/<a href="[^"]*#fh-cr-stay-' . $last . '"><strong>Test Bass 12<\/strong> · tank 621 &rarr;<\/a>\s*<span class="fh-cr-pastdue fh-cr-pastdue--block">Clean Room move was due 12-30-26 — still in the Spa\. Move the fish/', $card ) && 1 === substr_count( $card, '<details' ) );
pg_move( $store, $last, 221, $today );
check_same( 'the last one moved: building 600 is gone from both', array( array( 'clean-room-pastdue-b' . $b500 . '-finish' ), false ), array( array_column( pg_lines( $store ), 'key' ), strpos( pg_todo_html( $store ), 'Building 600' ) ) );

/* ------------------------------------------------------------------ */
echo "5. Several days in one building; fish that came later\n";

$store = new Fake_Store();
$early = pg_place( $store, 621, 'Test Tang', '2026-12-12', '2027-01-12' );
$late  = array( pg_place( $store, 611, 'Test Goby', '2026-12-15', '2027-01-12' ), pg_place( $store, 621, 'Test Wrasse', '2026-12-14', '2027-01-12' ) );
$lines = pg_lines( $store );
check_same( 'move days 12-27, 12-29 and 12-30: one line, "since" the earliest', array( 1, 'Building 600 is due to be moved to the Clean Room (since 12-27-26)' ), array( count( $lines ), $lines[0]['text'] ) );
$card = pg_todo_html( $store );
check( '… and each group behind it says its own day', false !== strpos( $card, 'Test Tang · tank 621 · 12-27-26' ) && false !== strpos( $card, 'Test Goby · tank 611 · 12-30-26' ) );
$new = pg_place( $store, 611, 'Test Blenny', '2026-12-26', '2027-01-23' );
$lines = pg_lines( $store );
check_same( 'a group five days in the same building is not due: the line itself says how many are, never "the building is due"', array( 1, 'Building 600: 3 of its 4 fish groups are due to be moved to the Clean Room (since 12-27-26)', 'They are still in the Spa, in 2 tanks. Moving them to Clean Room tanks records Finished QT.', 3 ), array( count( $lines ), $lines[0]['text'], $lines[0]['detail'], $lines[0]['count'] ) );
check( '… and the page it opens leaves it out', ! in_array( $new, pg_shown( $store, $lines[0]['url'] ), true ) && 3 === count( pg_shown( $store, $lines[0]['url'] ) ) );

/* ------------------------------------------------------------------ */
echo "6. A temporary tank is its own water\n";

$slot  = $store->tank_by_number( 901 );
$setup = $store->insert_setup( array( 'tank_id' => (int) $slot['id'], 'slot' => 1, 'name' => 'Hospital A', 'kind' => 'quarantine', 'gallons' => 10, 'template' => (string) $protocols['default'], 'start_date' => '2026-12-15', 'steps' => $protocols['templates'][ $protocols['default'] ] ) );
$temp  = array( pg_place( $store, 901, 'Test Angel', '2026-12-15', '2027-01-12' ), pg_place( $store, 901, 'Test Basslet', '2026-12-15', '2027-01-12' ) );
$lines = pg_lines( $store );
$own   = array_values( array_filter( $lines, static function ( $l ) { return false !== strpos( $l['key'], '-t901-' ); } ) );
check_same( 'its own line, by the name To do gives it; its tank for the Shop App', array( 2, 'TEMP 1 · 901 · Hospital A is due to be moved to the Clean Room (since 12-30-26)', '2 fish groups are still in it. Moving them to Clean Room tanks records Finished QT.', 901 ), array( count( $lines ), $own[0]['text'] ?? '', $own[0]['detail'] ?? '', $own[0]['tank'] ?? 0 ) );
check_same( '… its link: the tank\'s groups', $temp, pg_shown( $store, $own[0]['url'] ?? '' ) );

/* ------------------------------------------------------------------ */
echo "7. The other cases, and a group with two\n";

$F = Past_Due::FINISH;
$R = Past_Due::READY_SPA;
$A = Past_Due::FINISH_AFTER_READY;
$S = Past_Due::SUGGESTED;
$words = static function ( array $tanks ) {
	return array_map( static function ( $l ) { return $l['text'] . ' | ' . $l['detail']; }, Past_Due::today_lines( $tanks ) );
};
check_same(
	'two groups late for both: they count in both lines, the move first',
	array(
		'Building 600 is due to be moved to the Clean Room (since 12-20-26) | 3 fish groups in 2 tanks are still in the Spa. Moving them to Clean Room tanks records Finished QT.',
		'Building 600: 2 fish groups have reached their Ready to ship day (since 12-28-26) | They are still in the Spa, in 1 tank. Move them to Clean Room tanks, or change their Ready to ship day.',
	),
	$words( array( pg_tank( 621, array( pg_stay( 1, 621, array( $F => '2026-12-20', $R => '2026-12-28' ) ), pg_stay( 2, 621, array( $F => '2026-12-20', $R => '2026-12-31' ) ) ) ), pg_tank( 611, array( pg_stay( 3, 611, array( $F => '2026-12-22' ) ) ) ) ) )
);
check_same(
	'only one of them has the second case: that one is named for it, and only for it',
	array(
		'Building 600 is due to be moved to the Clean Room (since 12-20-26) | 2 fish groups in 1 tank are still in the Spa. Moving them to Clean Room tanks records Finished QT.',
		'Action needed: Test Goby 1, tank 621: head ready_spa | todo ready_spa',
	),
	$words( array( pg_tank( 621, array( pg_stay( 1, 621, array( $F => '2026-12-20', $R => '2026-12-28' ) ), pg_stay( 2, 621, array( $F => '2026-12-20' ) ) ) ) ) )
);
check_same(
	'one group alone in its water keeps every reason on its own line',
	array( 'Action needed: Test Goby 1, tank 621: head finish; head ready_spa | todo finish todo ready_spa' ),
	$words( array( pg_tank( 621, array( pg_stay( 1, 621, array( $F => '2026-12-20', $R => '2026-12-28' ) ) ) ) ) )
);
check_same(
	'a late medication run moved the move: one day, then several',
	array(
		'Building 600: Clean Room move now 01-05-27, after the Ready to ship day of 2 fish groups | A late medication run moved it. Change their Ready to ship day, which customers read, or keep it.',
		'Building 600: Clean Room move now from 01-05-27, after the Ready to ship day of 2 fish groups | A late medication run moved it. Change their Ready to ship day, which customers read, or keep it.',
	),
	array_merge( $words( array( pg_tank( 621, array( pg_stay( 1, 621, array( $A => '2027-01-05' ) ), pg_stay( 2, 621, array( $A => '2027-01-05' ) ) ) ) ) ), $words( array( pg_tank( 621, array( pg_stay( 1, 621, array( $A => '2027-01-05' ) ), pg_stay( 2, 621, array( $A => '2027-01-08' ) ) ) ) ) ) )
);
$waits = array( 'reserved' => 1 );
$clean = array( pg_tank( 221, array( pg_stay( 1, 221, array( $S => '2026-12-10' ), $waits ), pg_stay( 2, 221, array( $S => '2026-12-12' ), array( 'on_invoice' => 1 ) ), pg_stay( 3, 221, array( $S => '2025-05-01' ) ), pg_stay( 4, 221, array( $S => '2025-05-01' ) ) ), 2 ) );
check_same(
	'no Ready to ship day: the groups a customer waits for by building; the others stay the one count line',
	array(
		'Building 200: 2 fish groups have no Ready to ship day (suggested since 12-10-26) | Their suggested day has passed and customers wait for some of these fish. Set the real Ready to ship days.',
		'Action needed: 2 fish groups have no Ready to ship day, and their suggested day has passed | Set each one\'s real Ready to ship day: Ready to ship… on the Fish groups tab, or Dates on the phone.',
	),
	$words( $clean )
);
parse_str( (string) parse_url( Past_Due::today_lines( $clean )[0]['url'], PHP_URL_QUERY ), $query );
check_same( '… its link shows the two, never the old ones', array( 1, 2 ), array_column( Admin::narrow_stays( array_map( static function ( $s ) { return $s + array( 'building_id' => 2 ); }, $clean[0]['occupants'] ), Admin::filters_from_request( $query ) ), 'id' ) );
$both = $words( array( pg_tank( 621, array( pg_stay( 1, 621, array( $F => '2026-12-20', $S => '2026-12-25' ) ), pg_stay( 2, 621, array( $F => '2026-12-20', $S => '2026-12-25' ) ) ) ) ) );
check_same( 'late for the move with no Ready to ship day nobody waits for: one building line, and counted in the one line', array( 2, true, true ), array( count( $both ), 0 === strpos( $both[0], 'Building 600 is due' ), 0 === strpos( $both[1], 'Action needed: 2 fish groups have no Ready to ship day' ) ) );

check_same(
	'two late groups among newcomers: said in the line; a group with no fish left is not one of them',
	array( 'Building 600: 2 of its 4 fish groups are due to be moved to the Clean Room (since 12-20-26) | They are still in the Spa, in 1 tank. Moving them to Clean Room tanks records Finished QT.' ),
	$words( array( pg_tank( 621, array( pg_stay( 1, 621, array( $F => '2026-12-20' ) ), pg_stay( 2, 621, array( $F => '2026-12-20' ) ), pg_stay( 3, 621, array() ), pg_stay( 4, 621, array() ), pg_stay( 5, 621, array(), array( 'qty_live' => 0 ) ) ) ) ) )
);
check_same(
	'… in a temporary tank the same',
	array( 'TEMP 1 · 901 · Hospital A: 2 of its 3 fish groups are due to be moved to the Clean Room (since 12-20-26) | They are still in it. Moving them to Clean Room tanks records Finished QT.' ),
	$words( array( pg_temp( 901, 'Hospital A', array( pg_stay( 1, 901, array( $F => '2026-12-20' ) ), pg_stay( 2, 901, array( $F => '2026-12-20' ) ), pg_stay( 3, 901, array() ) ) ) ) )
);
check_same(
	'two cases on one day: the move first; two buildings on one day: by their numbers, whatever order the room has them in',
	array( 'b5-finish', 'b6-finish', 'b5-ready_spa' ),
	array_column(
		Past_Due::todo_list(
			array(
				pg_tank( 621, array( pg_stay( 1, 621, array( $F => '2026-12-20' ) ), pg_stay( 2, 621, array( $F => '2026-12-20' ) ) ), 6 ),
				pg_tank( 521, array( pg_stay( 3, 521, array( $R => '2026-12-20', $F => '2026-12-20' ) ), pg_stay( 4, 521, array( $R => '2026-12-20', $F => '2026-12-20' ) ) ), 5 ),
			)
		)['entries'],
		'key'
	)
);

// Whatever the mix, every case of every group is said once: by its water's line, its own line or the count line.
mt_srand( 4645 );
$lost = array();
for ( $round = 0; $round < 60; $round++ ) {
	$tanks = array();
	$want  = array();
	$id    = 0;
	foreach ( array( array( 621, 6 ), array( 611, 6 ), array( 521, 5 ), array( 901, 0 ), array( 902, 0 ) ) as $place ) {
		$stays = array();
		for ( $n = mt_rand( 0, 3 ); $n > 0; $n-- ) {
			$reasons = array();
			foreach ( Past_Due::GATHERED as $case ) {
				if ( mt_rand( 0, 2 ) < 1 ) {
					$reasons[ $case ] = '2026-12-' . sprintf( '%02d', mt_rand( 1, 28 ) );
				}
			}
			$id++;
			$stays[] = pg_stay( $id, $place[0], $reasons, mt_rand( 0, 1 ) ? $waits : array() );
			foreach ( array_keys( $reasons ) as $case ) {
				$want[] = $id . '|' . $case;
			}
		}
		$tanks[] = $place[1] > 0 ? pg_tank( $place[0], $stays, $place[1] ) : pg_temp( $place[0], '', $stays );
	}
	$all = Past_Due::todo_list( $tanks );
	$got = array();
	foreach ( $all['entries'] as $entry ) {
		foreach ( $entry['groups'] as $group ) {
			foreach ( 'water' === $entry['type'] ? array( $entry['case'] ) : array_column( $group['reasons'], 'case' ) as $case ) {
				$got[] = $group['id'] . '|' . $case;
			}
		}
	}
	$dues = array_column( $all['entries'], 'due' );
	$sort = $dues;
	sort( $sort );
	$gone = array_diff( $want, $got );
	if ( count( $got ) !== count( array_unique( $got ) ) || array_diff( $got, $want ) || count( $gone ) !== $all['suggested'] || $sort !== $dues || array_filter( $gone, static function ( $g ) { return false === strpos( $g, '|suggested' ); } ) ) {
		$lost[] = array( $round, $want, $got, $all['suggested'] );
	}
}
check( 'sixty invented rooms: no case lost, none said twice, none made up; the most overdue first', array() === $lost, json_encode( array_slice( $lost, 0, 1 ) ) );

/* ------------------------------------------------------------------ */
echo "8. The cap, the cut, the whole way to the page\n";

$tanks = array();
for ( $i = 1; $i <= 6; $i++ ) {
	$tanks[] = pg_tank( $i * 100 + 21, array( pg_stay( $i * 10, 21, array( $F => '2026-12-20', $R => '2026-12-2' . $i ) ), pg_stay( $i * 10 + 1, 21, array( $F => '2026-12-20', $R => '2026-12-2' . $i ) ) ), $i );
}
$lines = Past_Due::today_lines( $tanks );
check_same( 'six buildings with two cases: eight lines, then the rest — of groups already named, so never "more groups"', array( 9, 'Action needed: more is past due, for 8 fish groups' ), array( count( $lines ), end( $lines )['text'] ) );
check_same( '… the buildings on one day in the order of their numbers', array( 'Building 100', 'Building 200', 'Building 300' ), array_map( static function ( $l ) { return substr( $l['text'], 0, 12 ); }, array_slice( $lines, 0, 3 ) ) );
$tanks = array();
for ( $i = 1; $i <= 10; $i++ ) {
	$tanks[] = pg_tank( 10 + $i, array( pg_stay( $i * 10, 21, array( $F => '2026-12-20' ) ), pg_stay( $i * 10 + 1, 21, array( $F => '2026-12-20' ) ) ), $i );
}
$lines = Past_Due::today_lines( $tanks );
check_same( 'ten buildings: eight lines, then "4 more fish groups" to the whole list', array( 9, 'Action needed: 4 more fish groups past due', 4, true ), array( count( $lines ), end( $lines )['text'], end( $lines )['count'], false !== strpos( end( $lines )['url'], 'past_due=1' ) ) );

// Eight older single fish groups, each in its own water, and a whole building one day late: the building is never behind "N more".
$tanks = array();
for ( $i = 1; $i <= 9; $i++ ) {
	$tanks[] = pg_tank( $i * 100 + 21, array( pg_stay( $i, $i * 100 + 21, array( $F => '2026-12-0' . $i ) ) ), $i );
}
$tanks[] = pg_tank( 1021, array_map( static function ( $n ) use ( $F ) { return pg_stay( 100 + $n, 1021, array( $F => '2026-12-30' ) ); }, range( 1, 12 ) ), 10 );
$lines   = Past_Due::today_lines( $tanks );
check_same(
	'a building due to be moved is always one of the eight, in its place by its day; two older single groups wait behind "2 more"',
	array( 9, 'Test Goby 7, tank 721', 'Building 1000 is due to be moved to the Clean Room (since 12-30-26)', 'Action needed: 2 more fish groups past due' ),
	array( count( $lines ), substr( $lines[6]['text'], 15, 21 ), $lines[7]['text'], $lines[8]['text'] )
);
check_same( '… no line at all asked for: only "N more"', array( 'Action needed: 21 more fish groups past due' ), array_column( Past_Due::today_lines( $tanks, 0 ), 'text' ) );

$long = str_repeat( 'Long Name ', 5 ) . 'Hospital 9';   // Sixty characters: the most a name can have.
$wide = str_repeat( 'é', 30 );                          // Sixty bytes.
$bad  = array();
foreach ( array( $long, $wide ) as $name ) {
	foreach ( Past_Due::GATHERED as $case ) {
		$stays = array();
		for ( $i = 1; $i <= 120; $i++ ) {
			$stays[] = pg_stay( $i, 901, array( $case => $i > 1 ? '2026-12-24' : '2026-12-22' ), $waits );
		}
		$house = pg_tank( 621, $stays );
		$house['building']['name'] = $name;
		foreach ( array( array( $house, $name ), array( pg_temp( 901, $name, $stays ), 'TEMP 1 · 901' ) ) as $case_of ) {
			$raw  = Past_Due::today_lines( array( $case_of[0] ) );
			$page = Model::extra_lines( $raw );
			if ( 1 !== count( $page ) || $page[0]['text'] !== $raw[0]['text'] || $page[0]['detail'] !== $raw[0]['detail'] || 0 !== strpos( $page[0]['text'], $case_of[1] ) || false === strpos( $page[0]['text'], '12-22-26' ) || false !== strpos( $page[0]['text'] . $page[0]['detail'], '…' ) || $page[0]['key'] !== $raw[0]['key'] ) {
				$bad[] = array( $case, $page );
			}
		}
	}
}
// Fish not due in the same water make a longer line; a name longer than any typed today (sixty bytes) is left out for a temporary tank, never cut.
$some   = array_map( static function ( $n ) use ( $F ) { return pg_stay( $n, 901, $n > 20 ? array( $F => '2026-12-22' ) : array() ); }, range( 1, 140 ) );
$house  = pg_tank( 621, $some );
$house['building']['name'] = $wide;
check_same(
	'120 of 140 groups due, the longest names: whole; a longer one: "TEMP 1 · 901"',
	array( $wide . ': 120 of its 140 fish groups are due to be moved to the Clean Room (since 12-22-26)', 'TEMP 1 · 901 · ' . $wide . ': 120 of its 140 fish groups are due to be moved to the Clean Room (since 12-22-26)', 'TEMP 1 · 901: 120 of its 140 fish groups are due to be moved to the Clean Room (since 12-22-26)' ),
	array( Model::extra_lines( Past_Due::today_lines( array( $house ) ) )[0]['text'], Model::extra_lines( Past_Due::today_lines( array( pg_temp( 901, $wide, $some ) ) ) )[0]['text'], Model::extra_lines( Past_Due::today_lines( array( pg_temp( 901, $wide . $wide, $some ) ) ) )[0]['text'] )
);
check( 'the longest names, 120 groups, every case: the Today page (160 at most) never cuts the name, the day or what to do; the key comes through whole', array() === $bad, json_encode( array_slice( $bad, 0, 2 ) ) );
check_same( 'the page keeps the tank only when all stand in one (the Shop App opens it)', array( 901, null ), array( Model::extra_lines( Past_Due::today_lines( array( pg_temp( 901, 'Hospital A', array( pg_stay( 1, 901, array( $F => '2026-12-20' ) ), pg_stay( 2, 901, array( $F => '2026-12-20' ) ) ) ) ) ) )[0]['tank'] ?? null, Model::extra_lines( Past_Due::today_lines( array( pg_tank( 621, array( pg_stay( 1, 621, array( $F => '2026-12-20' ) ) ) ), pg_tank( 611, array( pg_stay( 2, 611, array( $F => '2026-12-20' ) ) ) ) ) ) )[0]['tank'] ?? null ) );

fh_finish();
