<?php
/**
 * Not a test: prints, as JSON, the real markup and REST answers of one
 * invented contest at the moments a visitor's open page lives through, for
 * tests/live-page.test.js (it loads this markup into its fake page and runs
 * the real stage.js on it):
 *   open      the contest page 30 seconds before the closing time
 *   closed    the page and the REST view just after it
 *   decided   the REST view and a fresh page once the winner is on record
 *   owner     the decided page as the owner sees it (Copy for the forum)
 *
 * Run from the plugin root:  php includes/sections/events/tests/fixtures/live-page.php
 *
 * @package FisHotel\Misc\Sections\Events
 */

require_once dirname( __DIR__ ) . '/core-fixtures.php';

if ( ! function_exists( 'wp_enqueue_script' ) ) {
	function wp_enqueue_script( $h, $src = '', $deps = array(), $ver = false, $foot = false ) {
	}
}
if ( ! function_exists( 'wp_add_inline_script' ) ) {
	function wp_add_inline_script( $h, $code, $where = 'after' ) {
	}
}

use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Contest_Store;
use FisHotel\Misc\Sections\Events\Core\Ctx;
use FisHotel\Misc\Sections\Events\Core\Event_Pages;

fh_core_fixtures();
fh_zone( 'America/Chicago' );
update_option( 'permalink_structure', '/%postname%/' );
$zone = new DateTimeZone( 'America/Chicago' );
$c0   = fh_add_contest( array( 'title' => 'Tank', 'short' => 'tank', 'from' => '2031-01-01', 'to' => '2031-01-04', 'closes_at' => '2031-01-04 21:00', 'announce_on' => '2031-01-05' ) );
$cid  = fh_add_contest( array( 'title' => 'Photo', 'short' => 'photo', 'from' => '2031-01-05', 'to' => '2031-01-07', 'closes_at' => '2031-01-07 21:00', 'announce_on' => '2031-01-08' ) );
$eid  = Contest_Store::contest( $cid )['event'];

/** The contest page as a visitor (or the owner) gets it. */
function fh_live_page( $eid, $cid, $owner = false ) {
	$GLOBALS['fh_caps'] = $owner ? array( 'manage_options' ) : array();
	return Event_Pages::contest_html( Contest_Store::event( $eid ), Contest_Store::contest( $cid ) );
}

$out = array( 'contest' => $cid );
Clock::freeze( new DateTimeImmutable( '2031-01-07 20:59:30', $zone ) );
$out['open_html'] = fh_live_page( $eid, $cid );
Contest_Store::run_act( $cid, 'save_entries', array( 'entries' => "Ann\nBob\nCy" ), new Ctx( Clock::now(), 'Owner', 'random_int', 'core' ) );
Clock::freeze( new DateTimeImmutable( '2031-01-07 21:00:30', $zone ) );
$out['closed_html'] = fh_live_page( $eid, $cid );
$out['closed_view'] = Event_Pages::rest_view( $cid );
Clock::freeze( new DateTimeImmutable( '2031-01-08 10:00:00', $zone ) );
$r = Contest_Store::run_act( $cid, 'record', array(), new Ctx( Clock::now(), 'Owner', 'random_int', 'core' ) );
if ( '' !== $r['error'] ) {
	fwrite( STDERR, 'record: ' . $r['error'] . "\n" );
	exit( 1 );
}
$out['decided_view'] = Event_Pages::rest_view( $cid );
$out['decided_html'] = fh_live_page( $eid, $cid );
$out['owner_html']   = fh_live_page( $eid, $cid, true );
echo wp_json_encode( $out );
