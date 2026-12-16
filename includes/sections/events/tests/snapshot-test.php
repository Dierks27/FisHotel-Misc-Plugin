<?php
/**
 * Existing stored data shows exactly as before. With the new Events
 * options empty, the HTML of /giveaways/, /giveaways/finale/,
 * /giveaways/frenzy/, an archived record-1 and [fishotel_giveaways], the
 * public board and wheel answers, and the two game files are byte for byte
 * what the code before events-as-modules gave for the same stored data.
 * The sha256s below were taken by running this very scenario on the base
 * commit (d0160d9), before any of the new code existed.
 *
 * Run from the plugin root:  php includes/sections/events/tests/snapshot-test.php
 * Print the hashes instead:  FHE_SNAPSHOT_PRINT=1 php …/snapshot-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once FISHOTEL_MISC_PATH . 'includes/sections/events/class-events.php';
\FisHotel\Misc\Sections\Events\Events::load();
require_once __DIR__ . '/fixtures/frenzy-before-rounds.php';

use FisHotel\Misc\Sections\Events\Api;
use FisHotel\Misc\Sections\Events\Catalog;
use FisHotel\Misc\Sections\Events\Pages;
use FisHotel\Misc\Sections\Events\Store;
use FisHotel\Misc\Sections\Events\Wheel;

/** The hashes of the base commit (d0160d9). */
const FH_BASE = array(
	'list'      => '11acbfd638237e114d76498512ab1fec4649a5464eb9580c6fd4f62b630323d5',
	'finale'    => 'fc00cc558377fb51d267d61cef4c481acfad57cf8eaa6c44badb8fc657ab1671',
	'frenzy'    => '07554168ffc2b16655d479d1f32fd49debf7f81bdfb0c7dd240908eba1248a27',
	'record-1'  => 'b83d1b0b0f3342a3781cfb92e46c842b2edcfaea6f64d141f1a88b4975be8ad7',
	'shortcode' => '11acbfd638237e114d76498512ab1fec4649a5464eb9580c6fd4f62b630323d5',
	'board'     => 'ad8466d184f416ae71427168b36c1c3d84dbe9e1e7ab02f42d05233ea4e90313',
	'wheel'     => '53712c3fc83285b44eb7f8c0398a32942f210a6273ea25234519794fc725dea5',
	'frenzy.html' => '2d1d7cef9b24309a5262d3886e5de0609b6403ad49ff1b1ecbc9e1880303da21',
	'wheel.html'  => '3bebfa84bcb3843fe7fab6b6ea1ec932abeb9f24df0264c84b9e40e55e2e7b18',
);

/** The list with one public event (its card, the finale card left out), pinned when it was built (Track P). */
const FH_EVENT_LIST = '892dea3322b4298d287cb92299bbeda45dd84e817a825567afe548d8f7b5fe5b';

global $wpdb;
$wpdb->create_scores_table();
update_option( 'permalink_structure', '/%postname%/' );

// The stored data: scores (old slug included, a name to escape), a closed
// game with its winner, a drawn wheel with a winner set aside, the owner's
// drawing drawn and archived (record-1), then refilled.
$fh_hash = hash( 'sha256', 'secret-ip' );
foreach ( array( array( 'frenzy', 'Reef<b>Dad</b>', 990 ), array( 'fishmas', 'GobyGal', 900 ), array( 'frenzy', 'Tang & "Tamer"', 500 ), array( 'frenzy', 'GobyGal', 950 ) ) as $fh_r ) {
	$wpdb->insert( 'wp_fhe_scores', array( 'event' => $fh_r[0], 'name' => $fh_r[1], 'score' => $fh_r[2], 'ip_hash' => $fh_hash, 'created' => '2031-01-05 10:00:00' ) );
}
$GLOBALS['fh_now'] = '2031-01-06 21:00:00';
Store::close_game( 'frenzy' );
Store::mark_winners( 'frenzy', array( 'Reef<b>Dad</b>' ), 'Top score, checked against a forum screenshot' );

Catalog::add_drawing( 'Test drawing', 'A test prize', 'test-drawing' );
update_option( 'fhe_wheel_finale', array( 'entries' => Wheel::parse_entries( "SumpThing, 2\nCoral<i>Cathy</i>\nTangTamer" ), 'result' => null ), false );
$GLOBALS['fh_now'] = '2031-01-07 21:02:00';
$fh_d = Wheel::draw( Store::wheel( 'finale' ), function () { return 0; }, $GLOBALS['fh_now'], 'Shop Owner' );
Store::save_wheel( 'finale', $fh_d['wheel'] );
$GLOBALS['fh_now'] = '2031-01-08 09:00:00';
$fh_d = Wheel::set_aside( Store::wheel( 'finale' ), 'Did not answer in time', $GLOBALS['fh_now'], 'Shop Owner' );
Store::save_wheel( 'finale', $fh_d['wheel'] );
$fh_d = Wheel::draw( Store::wheel( 'finale' ), function () { return 1; }, $GLOBALS['fh_now'], 'Shop Owner' );
Store::save_wheel( 'finale', $fh_d['wheel'] );

update_option( 'fhe_wheel_test-drawing', array( 'entries' => Wheel::parse_entries( "ReefDad42\nGobyGal" ) ), false );
$GLOBALS['fh_now'] = '2031-01-09 20:00:00';
$fh_d = Wheel::draw( Store::wheel( 'test-drawing' ), function () { return 1; }, $GLOBALS['fh_now'], 'Shop Owner' );
Store::save_wheel( 'test-drawing', $fh_d['wheel'] );
$GLOBALS['fh_now'] = '2031-01-10 09:00:00';
Store::start_new_drawing( 'test-drawing' );
Store::save_entries( 'test-drawing', "CoralCathy\nTangTamer x2" );
$GLOBALS['fh_now'] = '2031-01-11 12:00:00';

$fh_got = array(
	'list'      => Pages::list_html(),
	'finale'    => Pages::record_html( 'finale' ),
	'frenzy'    => Pages::record_html( 'frenzy' ),
	'record-1'  => Pages::record_html( 'record-1' ),
	'shortcode' => Pages::shortcode(),
	'board'     => json_encode( Api::board( fh_req( 'frenzy' ) )->get_data() ),
	'wheel'     => json_encode( Api::wheel( fh_req( 'finale' ) )->get_data() ),
	// 0.46.36.1 added the rounds limit's lines: compared without them (fixtures/frenzy-before-rounds.php).
	'frenzy.html' => (string) fh_frenzy_before_rounds( (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/events/games/frenzy.html' ) ),
	'wheel.html'  => (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/events/games/wheel.html' ),
);

if ( getenv( 'FHE_SNAPSHOT_PRINT' ) ) {
	foreach ( $fh_got as $k => $v ) {
		echo "\t'" . $k . "' => '" . hash( 'sha256', (string) $v ) . "',\n";
	}
	exit( 0 );
}

echo "1. Every old page and answer is byte for byte the base commit's\n";
foreach ( FH_BASE as $k => $sha ) {
	check( $k . ' unchanged', isset( $fh_got[ $k ] ) && $sha === hash( 'sha256', (string) $fh_got[ $k ] ), isset( $fh_got[ $k ] ) ? substr( (string) $fh_got[ $k ], 0, 300 ) : 'missing' );
}
check( 'the record pages were really drawn (not a 404)', null !== $fh_got['finale'] && null !== $fh_got['frenzy'] && null !== $fh_got['record-1'] );
check( 'the list names the stored winners (the scenario is not empty)', false !== strpos( $fh_got['list'], 'Reef&lt;b&gt;Dad&lt;/b&gt;' ) );

echo "2. No new option was written by showing them\n";
$fh_new = $wpdb->get_col( "SELECT option_name FROM wp_options WHERE option_name LIKE 'fishotel\\_events\\_in\\_%' ESCAPE '\\' OR option_name LIKE 'fishotel\\_events\\_defs' ESCAPE '\\' OR option_name LIKE 'fishotel\\_events\\_record\\_%' ESCAPE '\\' OR option_name LIKE 'fishotel\\_events\\_sum\\_%' ESCAPE '\\'" );
check( 'none of the new rows exist', array() === $fh_new, json_encode( $fh_new ) );

// The event cards (public pages): an invented event whose contest names the
// finale card in `replaces`. Not public: every old page is still the base
// commit's. Public: the record pages and answers still are; the list gains
// the event card and leaves out the card it replaces.
require_once __DIR__ . '/core-fixtures.php';
fh_core_fixtures();
fh_zone( 'America/Chicago' );
\FisHotel\Misc\Sections\Events\Core\Clock::freeze( new DateTimeImmutable( '2031-01-11 12:00', new DateTimeZone( 'America/Chicago' ) ) );
fh_add_contest( array( 'title' => 'Thank-you draw', 'short' => 'thank-you', 'from' => '2031-01-10', 'to' => '2031-01-12', 'closes_at' => '2031-01-12 21:00', 'replaces' => 'finale' ), array( 'theme' => 'fishotel', 'public' => false ) );
$fh_pages = function () {
	return array(
		'list'      => Pages::list_html(),
		'finale'    => Pages::record_html( 'finale' ),
		'frenzy'    => Pages::record_html( 'frenzy' ),
		'record-1'  => Pages::record_html( 'record-1' ),
		'shortcode' => Pages::shortcode(),
		'board'     => json_encode( Api::board( fh_req( 'frenzy' ) )->get_data() ),
		'wheel'     => json_encode( Api::wheel( fh_req( 'finale' ) )->get_data() ),
	);
};

echo "3. An event that is not public changes nothing on the old pages\n";
foreach ( $fh_pages() as $k => $v ) {
	check( $k . ' unchanged', FH_BASE[ $k ] === hash( 'sha256', (string) $v ) );
}

echo "4. A public event: its card first, the card it replaces left out, every record page as before\n";
\FisHotel\Misc\Sections\Events\Core\Contest_Store::change_defs(
	function ( $d ) {
		foreach ( $d['events'] as $id => $e ) {
			$d['events'][ $id ]['public'] = true;
		}
		return $d;
	}
);
$fh_now = $fh_pages();
foreach ( array( 'finale', 'frenzy', 'record-1', 'board', 'wheel' ) as $k ) {
	check( $k . ' unchanged', FH_BASE[ $k ] === hash( 'sha256', (string) $fh_now[ $k ] ) );
}
check( 'the list starts Open now with the event card', 1 === preg_match( '#<section class="fhe-gw-group fhe-gw-open"><h2>Open now</h2><div class="fhe-gw-cards"><article class="fhe-ev-card fhe-theme-fishotel">#', $fh_now['list'] ) );
check( 'the finale card is left out of the list', false === strpos( $fh_now['list'], 'fhe_event=finale' ) && false === strpos( $fh_now['list'], '/play/finale/' ) && false === strpos( $fh_now['list'], '/giveaways/finale/' ) );
check( 'the other old cards are as before (the list without the event card and the finale card)', false !== strpos( $fh_now['list'], 'Reef&lt;b&gt;Dad&lt;/b&gt;' ) && false !== strpos( $fh_now['list'], '/giveaways/record-1/' ) );
check( 'the list with the event card is the pinned one', FH_EVENT_LIST === hash( 'sha256', $fh_now['list'] ), getenv( 'FHE_SNAPSHOT_PRINT_EVENT' ) ? hash( 'sha256', $fh_now['list'] ) : '' );
check( 'the shortcode is the same list', $fh_now['list'] === $fh_now['shortcode'] );

fh_finish();
