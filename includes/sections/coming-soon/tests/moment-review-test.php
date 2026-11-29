<?php
/**
 * Coming Soon moment — what the reviews found, pinned: the cache-lifetime
 * header is never sent on a page that holds a shopper's own cart, shop
 * session or notice; the first time the daily check is armed (just
 * updated, or the section switched back on) the moments already typed
 * get their event at once, not only after the next 00:10.
 *
 * Run from the plugin root:  php includes/sections/coming-soon/tests/moment-review-test.php
 */

require_once dirname( __DIR__, 2 ) . '/clean-room/tests/wp-stubs.php';
require_once dirname( __DIR__, 2 ) . '/clean-room/tests/fake-wp-extra.php';
require_once FISHOTEL_MISC_PATH . 'includes/sections/coming-soon/class-moment.php';

use FisHotel\Misc\Sections\Coming_Soon\Moment;

$GLOBALS['fh_notices'] = 0;
function wc_notice_count( $type = '' ) {
	return (int) $GLOBALS['fh_notices'];
}

$now                      = time();
$ahead                    = $now + 3 * DAY_IN_SECONDS;
$GLOBALS['fh_post_types'] = array( 711 => 'product' );
update_post_meta( 711, Moment::META_KEY, $ahead );
$GLOBALS['fh_request'] = array_merge( $GLOBALS['fh_request'], array( 'singular' => true, 'queried' => 711, 'logged_in' => false ) );

/* ------------------------------------------------------------------ */
echo "P1. No shareable header on a shopper's own page\n";

$_COOKIE = array();
check( 'a guest with nothing of their own: the header is sent', 0 === strpos( Moment::send_header(), 'Cache-Control: public, s-maxage=' ) );
foreach ( array( 'woocommerce_items_in_cart', 'woocommerce_cart_hash', 'wp_woocommerce_session_0f3a9c' ) as $cookie ) {
	$_COOKIE = array( $cookie => '1' );
	check_same( 'a guest with the cookie ' . $cookie . ': no header', '', Moment::send_header() );
}
$_COOKIE               = array();
$GLOBALS['fh_notices'] = 1;
check_same( 'a notice waiting ("… has been added to your cart"): no header', '', Moment::send_header() );
$GLOBALS['fh_notices'] = 0;
check_same( 'a cookie of another kind (a consent banner) does not count', false, Moment::personal( array( 'cookie_notice_accepted' => 'true' ) ) );

/* ------------------------------------------------------------------ */
echo "P2. The first time the daily check is armed, the moments get their event now\n";

$GLOBALS['fh_cron'] = array();
Moment::schedule_daily();
$runs = fh_cron_find( Moment::DAILY_HOOK );
check_same( 'the daily event at 00:10, and one run of it now', array( 'daily', false ), array( $runs[0]['recurrence'] ?? '', $runs[1]['recurrence'] ?? '' ) );
check( '… the one-off run is due now', abs( (int) ( $runs[1]['ts'] ?? 0 ) - time() ) <= 2 );
Moment::schedule_daily();
check_same( 'armed already: nothing more', 2, count( fh_cron_find( Moment::DAILY_HOOK ) ) );

fh_finish();
