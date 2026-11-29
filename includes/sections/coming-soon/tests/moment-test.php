<?php
/**
 * Coming Soon — the release moment as an event (Moment): writing,
 * changing and deleting `_fh_release_datetime` leaves exactly one single
 * event at the moment + 1 s for a moment ahead and none for one that
 * passed or was deleted (whichever writer: the product's box or the
 * Stays tab's button — both write the meta); the event fires
 * fishotel_cs_moment_reached and then always purges the page, urgently,
 * with the real-dates switch on or off and the Clean Room off; the daily
 * check puts back a missing event; a Coming Soon page tells a shared
 * cache to keep it no longer than the moment (at least 60 s), and no
 * other page gets that header from here.
 *
 * Run from the plugin root:  php includes/sections/coming-soon/tests/moment-test.php
 */

require_once dirname( __DIR__, 2 ) . '/clean-room/tests/wp-stubs.php';
require_once dirname( __DIR__, 2 ) . '/clean-room/tests/fake-wp-extra.php';
require_once FISHOTEL_MISC_PATH . 'includes/sections/coming-soon/class-moment.php';

use FisHotel\Misc\Page_Purge;
use FisHotel\Misc\Sections\Coming_Soon\Moment;

$tz    = new DateTimeZone( 'America/Chicago' );
$ts    = static function ( $local ) use ( $tz ) {
	return ( new DateTimeImmutable( $local, $tz ) )->getTimestamp();
};
$now   = time();
$ahead = $now + 7 * DAY_IN_SECONDS;
$GLOBALS['fh_post_types'] = array( 701 => 'product', 702 => 'product' );

Moment::register();

/* ------------------------------------------------------------------ */
echo "59. One event at the moment + 1 s, whoever writes the meta\n";

update_post_meta( 701, Moment::META_KEY, $ahead );
check_same( 'written (the product box, the Stays button: both update the meta): one event at the moment + 1 s', array( array( $ahead + 1 ) ), array( array_column( fh_cron_find( Moment::HOOK, array( 701 ) ), 'ts' ) ) );
update_post_meta( 701, Moment::META_KEY, $ahead + 3600 );
check_same( 'changed: still exactly one, at the new moment + 1 s', array( $ahead + 3601 ), array_column( fh_cron_find( Moment::HOOK, array( 701 ) ), 'ts' ) );
update_post_meta( 701, Moment::META_KEY, $now - 60 );
check_same( 'set to a moment that passed: none', array(), fh_cron_find( Moment::HOOK, array( 701 ) ) );
update_post_meta( 701, Moment::META_KEY, $ahead );
delete_post_meta( 701, Moment::META_KEY );
check_same( 'deleted: none', array(), fh_cron_find( Moment::HOOK, array( 701 ) ) );
update_post_meta( 702, Moment::META_KEY, $ahead );
update_post_meta( 701, Moment::META_KEY, $ahead + 10 );
check_same( 'two products: one event each, by their id', array( 1, 1 ), array( count( fh_cron_find( Moment::HOOK, array( 701 ) ) ), count( fh_cron_find( Moment::HOOK, array( 702 ) ) ) ) );
update_post_meta( 701, '_price', '12' );
check_same( 'another meta key: nothing moves', array( $ahead + 11 ), array_column( fh_cron_find( Moment::HOOK, array( 701 ) ), 'ts' ) );
$src = file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/coming-soon/class-moment.php' );
check( 'class-moment.php names no Clean Room class', false === strpos( $src, 'Clean_Room' ) );

/* ------------------------------------------------------------------ */
echo "60. The moment: tell, then always purge — never put off\n";

fh_hook_breeze();
$heard = array();
add_action(
	Moment::REACHED,
	static function ( $id ) use ( &$heard ) {
		$heard[] = array( $id, $GLOBALS['fh_purged']['breeze'] ); // How many clears had run when it was told.
	}
);
update_option( Page_Purge::LAST_OPTION, time() - 30 ); // A clear 30 seconds ago: an ordinary one would be put off.
$did = Moment::fire( 701 );
check_same( 'fishotel_cs_moment_reached first, then the purge (urgent: not put off by the ten minutes)', array( array( array( 701, 0 ) ), 'cleared', 1, 1, array( 701 ) ), array( $heard, $did, $GLOBALS['fh_purged']['breeze'], $GLOBALS['fh_purged']['varnish'], $GLOBALS['fh_purged']['transients'] ) );
add_action(
	Moment::REACHED,
	static function () {
		throw new RuntimeException( 'a listener failed' );
	}
);
check_same( 'a listener that fails does not stop the purge', 'cleared', Moment::fire( 702 ) );
check( 'the switch "Show real quarantine dates" is not read here: on or off, the purge runs', false === strpos( $src, 'public_dates' ) && false === strpos( $src, 'Settings' ) );

/* ------------------------------------------------------------------ */
echo "Daily: a missing event is put back\n";

$GLOBALS['fh_cron'] = array();
check_same( 'the two products with a moment ahead get their event back', 2, Moment::ensure_all() );
check_same( 'run again: nothing to add', 0, Moment::ensure_all() );
$GLOBALS['fh_cron'] = array();
Moment::schedule_daily();
$daily = fh_cron_find( Moment::DAILY_HOOK );
check_same( 'the daily check at 00:10 site time', '00:10', ( new DateTimeImmutable( '@' . $daily[0]['ts'] ) )->setTimezone( $tz )->format( 'H:i' ) );

/* ------------------------------------------------------------------ */
echo "71. The cache lifetime of a Coming Soon page\n";

check_same( 'seconds to the moment', 3600, Moment::max_age( $now + 3600, $now ) );
check_same( 'at least 60', 60, Moment::max_age( $now + 5, $now ) );
check_same( 'no moment ahead: no header', 0, Moment::max_age( $now - 5, $now ) );
$GLOBALS['fh_request'] = array_merge( $GLOBALS['fh_request'], array( 'singular' => true, 'queried' => 702, 'logged_in' => false ) );
$header = Moment::send_header();
check( 'a Coming Soon fish page for a visitor: Cache-Control: public, s-maxage ≤ seconds to the moment', 1 === preg_match( '/^Cache-Control: public, s-maxage=(\d+)$/', $header, $m ) && (int) $m[1] <= $ahead - $now && (int) $m[1] >= 60, $header );
$GLOBALS['fh_request']['logged_in'] = true;
check_same( 'somebody logged in: no header from here', '', Moment::send_header() );
$GLOBALS['fh_request']['logged_in'] = false;
$GLOBALS['fh_request']['queried']   = 701;
update_post_meta( 701, Moment::META_KEY, $now - 100 );
check_same( 'a product whose moment passed: no header', '', Moment::send_header() );
$GLOBALS['fh_request']['singular'] = false;
check_same( 'not a product page: no header', '', Moment::send_header() );

fh_finish();
