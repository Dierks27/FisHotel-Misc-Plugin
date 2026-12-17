<?php
/**
 * Missed steps (0.46.39), step 8: the Board and the Tools Today page.
 *
 *   - the Board: a red line under a building's header ("Missed:
 *     Metronidazole (12-06-26) · copper reading (12-05-26) — answer on To
 *     do →", to the red box), the same on a temporary tank's card, and a
 *     red chip "2 missed" right after the To do chip; the Shop App's Board
 *     reads the same chip list;
 *   - Tools Today: one line (key clean-room-missed, group fish-room, tone
 *     bad, at most 160 characters, "… and N more"), linked to the red box;
 *     the To do line's detail gains "2 missed" and turns bad;
 *   - the same short words as the phone's strip;
 *   - a day with nothing missed: the Board's HTML and the Today lines are
 *     byte for byte what the store gives without the missed reads.
 *
 * Spa 500 (Building 500, b5, tanks 511, 512) runs 14 Day CM; a group
 * checked in on 12-01-26 = day 1; the first day judged is 11-01-26. Every
 * fish is invented.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/missed-board-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once dirname( __DIR__ ) . '/class-app-board.php';

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Admin_Temp;
use FisHotel\Misc\Sections\Clean_Room\App_Board;
use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Courses;
use FisHotel\Misc\Sections\Clean_Room\Dose;
use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Layout;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Sizes;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Todo;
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
foreach ( array( 'selected', 'checked', 'disabled' ) as $fh_word ) {
	if ( ! function_exists( $fh_word ) ) {
		eval( 'function ' . $fh_word . '( $a, $b = true, $echo = true ) { $o = (string) $a === (string) $b ? " ' . $fh_word . '=\"' . $fh_word . '\"" : ""; if ( $echo ) { echo $o; } return $o; }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- three one-line template stubs.
	}
}

update_option( Store::DB_VERSION_OPTION, Store::DB_VERSION );
update_option( Missed::OPTION, array( 'since' => '2026-11-01' ) );
$GLOBALS['fh_user_caps'][ Clean_Room::CAPABILITY ] = array( 8 );
$GLOBALS['fh_current_user']                       = 8;

$settings  = Settings::get();
$protocols = Settings::protocols();
$base      = array( 'actor_id' => 8, 'source' => 'qr' );

function d( $day ) {
	return sprintf( '2026-12-%02d', $day );
}

function fresh() {
	$store        = new Fake_Store();
	$store->clock = '2026-11-20 18:00:00';
	return $store;
}

function group( Fake_Store $store, $tank, $species, $qty, $date ) {
	global $settings;
	$tid = (int) $store->tank_by_number( $tank )['id'];
	$id  = $store->create_stay( array( 'species' => $species, 'checkin_date' => $date, 'tank_id' => $tid ) );
	$store->record_event( $id, array( 'type' => 'arrival', 'qty' => $qty, 'to_tank_id' => $tid, 'event_at' => Store::site_noon_utc( $date ) ), $date, $settings );
	return $id;
}

function log_on( Fake_Store $store, $date, $kind, $note, $value = null, $bid = 5 ) {
	return $store->log_building( $bid, array( 'kind' => $kind, 'value' => $value, 'note' => $note, 'logged_at' => Store::site_noon_utc( $date ) ) );
}

function perfect( Fake_Store $store, $start, $through, array $skip = array() ) {
	for ( $date = $start; strcmp( $date, $through ) <= 0; $date = Replay::add_days( $date, 1 ) ) {
		$day = Replay::day_number( $start, $date );
		$do  = static function ( $what ) use ( $skip, $date ) {
			return ! in_array( $what . '@' . $date, $skip, true );
		};
		if ( ( 1 === $day || 2 === $day ) && $do( 'cudose' ) ) {
			log_on( $store, $date, 'dose', Protocol::dose_text( 'copper', 34, 'ml' ), 34 );
		}
		if ( $day >= 2 && $day <= 15 && $do( 'cu' ) ) {
			log_on( $store, $date, 'copper', '', 2.4 );
		}
		if ( $day >= 2 && $day <= 12 && 0 === $day % 2 && $do( 'metro' ) ) {
			log_on( $store, $date, 'dose', Protocol::dose_text( 'metro', 5.1, 'g' ), 5.1 );
		}
		if ( ( 8 === $day || 14 === $day ) && $do( 'fluke' ) ) {
			log_on( $store, $date, 'dose', Protocol::dose_text( Courses::fluke_key(), 2, 'g' ), 2 );
		}
	}
}

/** The Board tab's HTML on a day (as Admin::render() draws it). */
function board_html( Fake_Store $store, $today ) {
	global $settings, $protocols;
	$room       = $store->room( $today, $settings, $protocols );
	$tanks      = $room['tanks'];
	$todo       = $room['todo'];
	$filters    = Admin::filters_from_request( array() );
	$labels_url = 'https://example.test/labels';
	$groups     = Layout::group( $store->buildings(), $tanks );
	$totals     = Admin::totals( $tanks );
	$doses      = Dose::board_doses( $store->latest_doses() );
	$sizes      = Sizes::standard( $store, $settings )['sizes'];
	$temp       = Admin_Temp::board( $store, $tanks, $protocols, $today );
	$origins    = Admin::origins( $store, $tanks );
	$no_product = 0;
	$flash      = '';
	$tab        = 'board';
	$tables_ok  = true;
	ob_start();
	include FISHOTEL_MISC_PATH . 'includes/sections/clean-room/views/board.php';
	return (string) ob_get_clean();
}

/* ------------------------------------------------------------------ */
echo "1. The short words: one name for one thing\n";

$s = fresh();
group( $s, 511, 'Test Goby', 4, d( 1 ) );
perfect( $s, d( 1 ), d( 6 ), array( 'cu@' . d( 5 ), 'metro@' . d( 6 ) ) );
$room   = $s->room( d( 7 ), $settings, $protocols );
$missed = $room['todo']['missed'];
check_same( 'the Board line of Building 500', 'Missed: Metronidazole (12-06-26) · copper reading (12-05-26) — answer on To do', Missed::board_text( $missed, 'b5' ) );
check_same( 'the phone strip names the same things the same way', 'Missed in this water: Metronidazole (12-06-26) · copper reading (12-05-26) — answer on To do', Missed::strip_text( $missed, 'b5' ) );
check_same( 'Building 600: nothing', '', Missed::board_text( $missed, 'b6' ) );
check_same( 'a QT start not made: "QT not started" with its day', array( 'QT not started (12-01-26)' ), Missed::short_parts( array( array( 'kind' => 'copper_start', 'due' => d( 1 ), 'water' => 'b5', 'where' => 'Building 500' ) ) ) );
check_same( 'two days of one thing: one name, both days, in order', array( 'copper reading in Building 500 (12-04-26, 12-05-26)' ), Missed::short_parts( array( array( 'kind' => 'copper_test', 'due' => d( 5 ), 'water' => 'b5', 'where' => 'Building 500' ), array( 'kind' => 'copper_test', 'due' => d( 4 ), 'water' => 'b5', 'where' => 'Building 500' ) ), true ) );

echo "2. The Board: the building's red line and the chip\n";
$html = board_html( $s, d( 7 ) );
$url  = Admin_Temp::todo_url() . '#fh-missed';
check( 'Building 500\'s header has the red line, linked to the red box', false !== strpos( $html, '<a class="fh-cr-building__missed" href="' . esc_url( $url ) . '">Missed: Metronidazole (12-06-26) · copper reading (12-05-26) — answer on To do &rarr;</a>' ), substr( $html, (int) strpos( $html, 'fh-cr-building__missed' ) - 20, 300 ) );
$fh_head = (string) strstr( (string) strstr( $html, '<h3>Building 500</h3>' ), '</header>', true );
check( '…inside the header, after its doses line', '' !== $fh_head && false !== strpos( $fh_head, 'fh-cr-building__missed' ) && strpos( $fh_head, 'fh-cr-building__missed' ) > (int) strpos( $fh_head, 'fh-cr-building__meta' ) && '&rarr;</a>' === substr( rtrim( $fh_head ), -10 ) );
check( 'only Building 500 has one', 1 === substr_count( $html, 'fh-cr-building__missed' ) );
$fh_todo_end = strpos( $html, '</a>', (int) strpos( $html, 'fh-cr-chip--todo' ) );
$fh_next     = false !== $fh_todo_end ? ltrim( substr( $html, $fh_todo_end + 4, 400 ) ) : '';
check( 'the chip "2 missed", red, right after the To do chip, linked to the red box', 0 === strpos( $fh_next, '<a class="fh-cr-chip fh-cr-chip--missed" href="' . esc_url( $url ) . '" title="' ) && false !== strpos( $fh_next, '"><strong>2</strong> missed &rarr;</a>' ), substr( $fh_next, 0, 300 ) );
$chips = Admin::summary_counts( Admin::totals( $room['tanks'] ), $room['todo'], 0 );
check_same( 'summary_counts(): the missed chip second, with its number and tone', array( 'todo', 'missed', 2, 'missed', 'missed' ), array( $chips[0]['key'], $chips[1]['key'], $chips[1]['n'], $chips[1]['label'], $chips[1]['tone'] ) );
$app = App_Board::counts( Admin::totals( $room['tanks'] ), $room['todo'], 0 );
check_same( 'the Shop App\'s Board: the same chip, opening the day\'s list', array( 'missed', 'list' ), array( $app[1]['key'], $app[1]['open'] ) );

echo "3. A temporary quarantine tank's card\n";
$t   = fresh();
$ctx = array( 'store' => $t, 'settings' => $settings, 'today' => d( 1 ), 'tank' => null, 'base' => $base );
Front_Desk::perform( 'setup', $ctx, array( 'slot' => 901, 'name' => 'Hospital', 'kind' => 'quarantine', 'gallons' => 10, 'template' => '14 Day CM', 'start_date' => d( 1 ) ) );
$slot = $t->tank_by_number( 901 );
group( $t, 901, 'Test Goby', 2, d( 1 ) );
$t->log_tank( (int) $slot['id'], array( 'kind' => 'dose', 'note' => Protocol::dose_text( 'copper', 2, 'ml' ), 'value' => 2, 'logged_at' => Store::site_noon_utc( d( 1 ) ) ) );
$t->log_tank( (int) $slot['id'], array( 'kind' => 'dose', 'note' => Protocol::dose_text( 'copper', 1, 'ml' ), 'value' => 1, 'logged_at' => Store::site_noon_utc( d( 2 ) ) ) );
$t->log_tank( (int) $slot['id'], array( 'kind' => 'dose', 'note' => Protocol::dose_text( 'metro', 0.3, 'g' ), 'value' => 0.3, 'logged_at' => Store::site_noon_utc( d( 2 ) ) ) );
$t->log_tank( (int) $slot['id'], array( 'kind' => 'copper', 'value' => 2.4, 'note' => '', 'logged_at' => Store::site_noon_utc( d( 2 ) ) ) );
$tm   = $t->room( d( 4 ), $settings, $protocols )['todo']['missed'];
$sw   = 's' . (int) $slot['setup']['id'];
$line = Missed::board_text( $tm, $sw );
check( 'its water has an open line (the 12-03 copper reading)', '' !== $line && false !== strpos( $line, 'copper reading (12-03-26)' ), $line );
$thtml = board_html( $t, d( 4 ) );
check( 'the card shows the same red line, linked to the red box', false !== strpos( $thtml, '<a class="fh-cr-building__missed fh-cr-building__missed--card" href="' . esc_url( $url ) . '">' . esc_html( $line ) . ' &rarr;</a>' ) );

echo "4. Tools Today\n";
$line = Missed::today_line( $missed, 'https://example.test/todo' );
check_same( 'one line: key, group, tone, count, link', array( 'clean-room-missed', 'fish-room', 'bad', 2, 'https://example.test/todo#fh-missed' ), array( $line['key'], $line['group'], $line['tone'], $line['count'], $line['url'] ) );
check_same( '…its words: where, what and when, in the same short words', 'Missed in the fish room: 2 — Metronidazole in Building 500 (12-06-26), copper reading in Building 500 (12-05-26).', $line['text'] );
$many = array();
foreach ( array( 'Water change 25 %', 'Formalin', 'Copper Power to 2.4', 'Copper reading', 'Glue the lid' ) as $i => $label ) {
	$many[] = array( 'kind' => 'step', 'step' => $label, 'due' => d( 2 + $i ), 'water' => 'b' . ( 5 + $i ), 'where' => 'Building ' . ( 500 + 100 * $i ) );
}
$long = Missed::today_line( array( 'count' => 5, 'items' => $many ), '' );
$fh_tail = (string) strrchr( $long['text'], ',' );
check( 'too long: cut at a whole part, "… and N more", at most 160 characters', strlen( $long['text'] ) <= 160 && false !== strpos( $fh_tail, '-26) … and ' ) && ' more.' === substr( $long['text'], -6 ), $long['text'] . ' (' . strlen( $long['text'] ) . ')' );
check_same( 'nothing open: no line', null, Missed::today_line( array( 'count' => 0, 'items' => array() ), '' ) );
$with = Missed::with_today_line( array( array( 'key' => 'clean-room-todo' ), array( 'key' => 'clean-room-missed', 'text' => 'old' ) ), $line );
check( 'with_today_line(): the old one replaced, never doubled', 2 === count( $with ) && $line === $with[1] );
check_same( 'with_today_line( null ): the lines as they were (an old one taken away)', array( array( 'key' => 'clean-room-todo' ) ), Missed::with_today_line( array( array( 'key' => 'clean-room-todo' ), array( 'key' => 'clean-room-missed' ) ), null ) );
$summary = Todo::summary( $room['todo'], 'https://example.test/todo' );
$todo_line = Todo::today_line( $summary );
check_same( 'the To do line: "2 missed" in its detail, tone bad', array( 2, 'bad' ), array( $summary['missed'] ?? null, $todo_line['tone'] ) );
check( '…the detail ends with "2 missed"', '2 missed' === $todo_line['detail'] || ' · 2 missed' === substr( $todo_line['detail'], -strlen( ' · 2 missed' ) ), $todo_line['detail'] );
$cr = (string) file_get_contents( dirname( __DIR__ ) . '/class-clean-room.php' );
check( 'the Today filter adds the line (Clean_Room::filter_today_lines() → Missed::today_line())', 1 === preg_match( '/function filter_today_lines.*?Missed::with_today_line\(.*?Missed::today_line\(/s', $cr ) );

echo "5. Nothing missed: the Board and Today as before\n";
$q = fresh();
group( $q, 511, 'Test Goby', 4, d( 1 ) );
perfect( $q, d( 1 ), d( 7 ) );
$o              = fresh();
$o->missed_off  = true;
group( $o, 511, 'Test Goby', 4, d( 1 ) );
perfect( $o, d( 1 ), d( 7 ) );
check( 'the Board\'s HTML byte for byte the same with and without the missed reads', board_html( $o, d( 7 ) ) === board_html( $q, d( 7 ) ) );
$sq = Todo::summary( $q->room( d( 7 ), $settings, $protocols )['todo'], 'u' );
$so = Todo::summary( $o->room( d( 7 ), $settings, $protocols )['todo'], 'u' );
check( 'the To do summary and its Today line the same, no "missed" key', $sq === $so && ! array_key_exists( 'missed', $sq ) && Todo::today_line( $sq ) === Todo::today_line( $so ) );
check_same( 'no missed line', null, Missed::today_line( $q->room( d( 7 ), $settings, $protocols )['todo']['missed'] ?? array(), 'u' ) );

echo "6. Readable in both admin looks\n";
$css = (string) file_get_contents( dirname( __DIR__ ) . '/css/clean-room-admin.css' );
check( 'the building line and the chip have their red, also under the dark admin look (which paints links blue)', 1 === preg_match( '/\.fh-cr-building__missed\s*\{[^}]*color:/', $css ) && 1 === preg_match( '/body\.fh-dark-admin a\.fh-cr-building__missed[^{]*\{[^}]*color:/', $css ) && 1 === preg_match( '/\.fh-cr-chip--missed\s*\{[^}]*color:/', $css ) && 1 === preg_match( '/body\.fh-dark-admin a\.fh-cr-chip--missed[^{]*\{[^}]*color:/', $css ) );

fh_finish();
