<?php
/**
 * Typing on a fish order is never lost quietly (0.46.35). The owner typed
 * Supplier, Received date and Notes on a NEW order page, later pasted
 * rows, pressed Read it and Add lines, and the saved order had the three
 * fields empty: the page had been reloaded in between (a reload, a tab the
 * browser discarded, a second tab). Nothing on the server dropped a field
 * that was posted (`order-import-admin-test.php` holds that); what changes:
 *
 *   1. the page's nonces come again with the heartbeat, the way wp-admin
 *      refreshes the post screen's (Admin::refresh_nonces() on
 *      wp_refresh_nonces), so a page left open for hours can still Save,
 *      Read it and Add lines without a reload;
 *   2. a request WordPress refuses itself (an old nonce: "-1"; logged out:
 *      "0") is said in plain words, with what was typed kept (the page
 *      code: clean-room-admin.test.js);
 *   3. a Ready to ship day typed and not saved goes with Add lines and is
 *      saved by the card's own rules (its nonce, its checks, its Health log
 *      line), so the import's reload no longer drops it;
 *   4. the browser's own "Leave this page?" (the page code, in
 *      clean-room-admin.test.js).
 *
 * Every supplier, fish and date here is invented.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/unsaved-typing-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Admin_Order_Import as AOI;
use FisHotel\Misc\Sections\Clean_Room\Admin_Workbook;
use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

$GLOBALS['fh_now'] = '2026-12-12 09:00:00';
$today             = '2026-12-12';

/* ================================================================== */
echo "1. The nonces come again with the heartbeat\n";

$GLOBALS['fh_filters'] = array();
( new Admin() )->init();
$GLOBALS['fh_user_caps'][ Clean_Room::CAPABILITY ] = array( 7 );
$GLOBALS['fh_current_user']                        = 7;

$asked = apply_filters( 'wp_refresh_nonces', array( 'heartbeat_nonce' => 'hb' ), array( Admin::REFRESH_KEY => '1' ), 'toplevel_page_x' );
check( 'the page asked: its nonces again (the one every Save, Read it and Add lines sends)', isset( $asked[ Admin::REFRESH_KEY ] ) && wp_create_nonce( Admin::NONCE_AJAX ) === ( $asked[ Admin::REFRESH_KEY ]['nonce'] ?? '' ), json_encode( $asked ) );
check( '… the settings nonce too (the saved import layouts use it)', wp_create_nonce( Settings::NONCE_ACTION ) === ( $asked[ Admin::REFRESH_KEY ]['settingsNonce'] ?? '' ) );
check( '… and WordPress\'s own answer is kept', 'hb' === ( $asked['heartbeat_nonce'] ?? '' ) );
check( '… no Ready to ship nonce when the page names no order', ! isset( $asked[ Admin::REFRESH_KEY ]['saleNonce'] ) );
// The review of 0.46.35: the Ready to ship card's nonce (one per order) was never renewed, so on a page open for hours
// its Save, and the day sent with Add lines, said "This form has expired" — and Add lines reloaded the page anyway.
$order_asked = apply_filters( 'wp_refresh_nonces', array(), array( Admin::REFRESH_KEY => '1', Admin::REFRESH_ORDER_KEY => '42' ), 'x' );
check( 'an order page names its order: the Ready to ship card\'s own nonce comes too', wp_create_nonce( Admin_Workbook::NONCE_SALE_DATE . 42 ) === ( $order_asked[ Admin::REFRESH_KEY ]['saleNonce'] ?? '' ) && wp_create_nonce( Admin::NONCE_AJAX ) === ( $order_asked[ Admin::REFRESH_KEY ]['nonce'] ?? '' ), json_encode( $order_asked ) );
$junk_asked = apply_filters( 'wp_refresh_nonces', array(), array( Admin::REFRESH_KEY => '1', Admin::REFRESH_ORDER_KEY => array( 'x' ) ), 'x' );
check( '… nothing for an order id that is no number', ! isset( $junk_asked[ Admin::REFRESH_KEY ]['saleNonce'] ) && isset( $junk_asked[ Admin::REFRESH_KEY ]['nonce'] ) );
$other = apply_filters( 'wp_refresh_nonces', array(), array( 'wp-refresh-post-nonces' => array( 'post_id' => 3 ) ), 'post' );
check( 'nothing for a page that did not ask (the post screen)', ! isset( $other[ Admin::REFRESH_KEY ] ) );
$GLOBALS['fh_current_user'] = 8;
$nobody                     = apply_filters( 'wp_refresh_nonces', array(), array( Admin::REFRESH_KEY => '1' ), 'x' );
check( 'nothing for someone who may not use the Systems page', ! isset( $nobody[ Admin::REFRESH_KEY ] ) );
$GLOBALS['fh_current_user'] = 7;
$js = (string) file_get_contents( dirname( __DIR__ ) . '/js/clean-room-admin.js' );
check( 'the page asks on every heartbeat and takes them into the settings the import and Save read', (bool) preg_match( "/heartbeat-send[^']*'[\\s\\S]{0,200}fishotel_cleanroom_nonces = 1/", $js ) && (bool) preg_match( "/heartbeat-tick[^']*'[\\s\\S]{0,120}takeNonces\\(cfg, data\\.fishotel_cleanroom_nonces\\)/", $js ) && Admin::REFRESH_KEY === 'fishotel_cleanroom_nonces' );
check( '… naming the order of an order page, and the card\'s nonce goes into its form', (bool) preg_match( "/data\\.fishotel_cleanroom_nonces_order = saleOrder;/", $js ) && (bool) preg_match( "/takeNonces\\(cfg, data\\.fishotel_cleanroom_nonces\\) && cfg\\.saleNonce\\) \\{[\\s\\S]{0,160}\\$\\('#fh-cr-sale-form'\\)\\.find\\('\\[name=\"_wpnonce\"\\]'\\)\\.val\\(cfg\\.saleNonce\\);/", $js ) && Admin::REFRESH_ORDER_KEY === 'fishotel_cleanroom_nonces_order' );
check( '… with the heartbeat fast while logged out, so they come seconds after the log-in', (bool) preg_match( "/'wp-auth-check'\\] === false[\\s\\S]{0,80}interval\\('fast'/", $js ) );
$words = (string) file_get_contents( dirname( __DIR__ ) . '/class-admin.php' );
check( 'the words for a refused request say nothing was saved and what was typed is still there', false !== strpos( $words, "'staleNonce'" ) && false !== strpos( $words, 'What you typed is still here.' ) && false !== strpos( $words, "'staleLogin'" ) && false !== strpos( $words, 'you are logged out' ) );

/* ================================================================== */
echo "2. A Ready to ship day typed before Add lines\n";

update_option( Clean_Room::OPTION_KEY, array( 'size_list' => array( 'Small', 'Medium' ) ) );
$ctx   = array( 'today' => $today, 'settings' => Settings::get(), 'actor_id' => 7 );
$store = new Fake_Store();
$saved = Admin_Workbook::save_order(
	$store,
	array(
		'ref'      => '',
		'supplier' => 'Reef Supply Co',
		'status'   => 'ordered',
		'notes'    => 'Typed and saved.',
		'lines'    => array( array( 'species' => 'Test Tang', 'qty_ordered' => '2', 'unit_price' => '20' ) ),
	),
	0,
	$today
);
$id    = (int) $saved['order_id'];
$form  = static function () use ( $store, $id ) {
	$order = $store->order( $id );
	$lines = array();
	foreach ( $order['lines'] as $line ) {
		$lines[] = array(
			'id'          => (string) $line['id'],
			'species'     => $line['species'],
			'qty_ordered' => (string) $line['qty_ordered'],
			'unit_price'  => (string) $line['unit_price'],
		);
	}
	return array(
		'order_id' => $id,
		'ref'      => $order['ref'],
		'supplier' => $order['supplier'],
		'status'   => $order['status'],
		'notes'    => 'Typed on the page, not saved yet.',
		'lines'    => $lines,
	);
};
$logged = array();
add_action(
	'fishotel_log',
	static function ( $level, $section, $text ) use ( &$logged ) {
		$logged[] = $text;
	},
	10,
	3
);
$rows  = "fish\tordered\nTest Goby\t3\n";
$sale  = array( 'date' => '2026-12-28', 'nonce' => wp_create_nonce( Admin_Workbook::NONCE_SALE_DATE . $id ) );
$p     = AOI::request( $store, array_merge( $form(), array( 'op' => 'preview', 'import' => wp_json_encode( array( 'text' => $rows, 'mode' => 'ordered' ) ) ) ), $ctx );
$c     = AOI::request( $store, array_merge( $form(), array( 'op' => 'confirm', 'import' => wp_json_encode( array( 'text' => $rows, 'mode' => 'ordered', 'token' => $p['token'], 'sale' => $sale ) ) ) ), $ctx );
check( 'the lines are added and the top card typed on the page is saved with them (as before)', empty( $c['error'] ) && 2 === count( $store->order( $id )['lines'] ) && 'Typed on the page, not saved yet.' === $store->order( $id )['notes'], json_encode( $c['error'] ?? '' ) );
check( 'the Ready to ship day typed and not saved is saved with them', '2026-12-28' === $store->order( $id )['sale_date'] );
check( '… the answer (kept for the reloaded page) says so', false !== strpos( $c['message'], 'Ready to ship: Order ' ) && false !== strpos( $c['message'], 'is ready to ship 12-28-26 (was not set).' ) && $c['message'] === $c['flash'] );
check( '… and the Health log has its line, as the card\'s own Save writes it', 1 === count( $logged ) && false !== strpos( $logged[0], 'Ready to ship day of fish order' ) && false !== strpos( $logged[0], 'not set → 12-28-26' ) );

$p   = AOI::request( $store, array_merge( $form(), array( 'op' => 'preview', 'import' => wp_json_encode( array( 'text' => "fish\tordered\nTest Wrasse\t1\n", 'mode' => 'ordered' ) ) ) ), $ctx );
$bad = AOI::request( $store, array_merge( $form(), array( 'op' => 'confirm', 'import' => wp_json_encode( array( 'text' => "fish\tordered\nTest Wrasse\t1\n", 'mode' => 'ordered', 'token' => $p['token'], 'sale' => array( 'date' => '2031-01-01', 'nonce' => $sale['nonce'] ) ) ) ) ), $ctx );
check( 'a day the card would refuse: the lines are added, the day is not, and the answer says why', empty( $bad['error'] ) && 3 === count( $store->order( $id )['lines'] ) && '2026-12-28' === $store->order( $id )['sale_date'] && false !== strpos( $bad['message'], 'The Ready to ship day you typed was not saved: ' ) && false !== strpos( $bad['message'], 'too far ahead' ) );

$p      = AOI::request( $store, array_merge( $form(), array( 'op' => 'preview', 'import' => wp_json_encode( array( 'text' => "fish\tordered\nTest Blenny\t1\n", 'mode' => 'ordered' ) ) ) ), $ctx );
$forged = AOI::request( $store, array_merge( $form(), array( 'op' => 'confirm', 'import' => wp_json_encode( array( 'text' => "fish\tordered\nTest Blenny\t1\n", 'mode' => 'ordered', 'token' => $p['token'], 'sale' => array( 'date' => '2026-12-20', 'nonce' => 'nope' ) ) ) ) ), $ctx );
check( 'without the card\'s own nonce the day is not saved', '2026-12-28' === $store->order( $id )['sale_date'] && false !== strpos( $forged['message'], 'The Ready to ship day you typed was not saved' ) );

$p     = AOI::request( $store, array_merge( $form(), array( 'op' => 'preview', 'import' => wp_json_encode( array( 'text' => "fish\tordered\nTest Cardinal\t1\n", 'mode' => 'ordered' ) ) ) ), $ctx );
$plain = AOI::request( $store, array_merge( $form(), array( 'op' => 'confirm', 'import' => wp_json_encode( array( 'text' => "fish\tordered\nTest Cardinal\t1\n", 'mode' => 'ordered', 'token' => $p['token'] ) ) ) ), $ctx );
check( 'an import with no day typed (the page sends none) is as before: the day stays, nothing said about it', '2026-12-28' === $store->order( $id )['sale_date'] && false === strpos( $plain['message'], 'Ready to ship' ) && 1 === count( $logged ) );

$new = new Fake_Store();
$p   = AOI::request( $new, array( 'order_id' => 0, 'supplier' => 'Reef Supply Co', 'op' => 'preview', 'import' => wp_json_encode( array( 'text' => $rows, 'mode' => 'ordered' ) ) ), $ctx );
$c   = AOI::request( $new, array( 'order_id' => 0, 'supplier' => 'Reef Supply Co', 'notes' => 'Kept.', 'op' => 'confirm', 'import' => wp_json_encode( array( 'text' => $rows, 'mode' => 'ordered', 'token' => $p['token'], 'sale' => $sale ) ) ), $ctx );
check( 'a new order has no Ready to ship card: a day posted with it is not used', empty( $c['error'] ) && null === $new->order( (int) $c['order_id'] )['sale_date'] && 'Reef Supply Co' === $new->order( (int) $c['order_id'] )['supplier'] && 'Kept.' === $new->order( (int) $c['order_id'] )['notes'] );

/* ================================================================== */
echo "3. A Ready to ship day typed before Check in\n";

// The walk of 0.46.35: a day typed and not saved, then "Check in received fish": the page reloaded and the day was
// gone, with no question. It goes with the check-in now, saved by the card's own rules.
$logged  = array();
$checkin = Admin_Workbook::save_order(
	$store,
	array(
		'ref'           => '',
		'supplier'      => 'Reef Supply Co',
		'status'        => 'received',
		'received_date' => '2026-12-11',
		'lines'         => array( array( 'species' => 'Test Tang', 'qty_ordered' => '2', 'qty_received' => '2', 'unit_price' => '20' ) ),
	),
	0,
	$today
);
$cid      = (int) $checkin['order_id'];
$settings = Settings::get();
$in       = Admin_Workbook::checkin_request( $store, $store->order( $cid ), array( 'sale' => array( 'date' => '2027-01-22', 'nonce' => wp_create_nonce( Admin_Workbook::NONCE_SALE_DATE . $cid ) ) ), $today, $settings, 7 );
check( 'the fish are checked in, and the day typed and not saved is saved with them', empty( $in['error'] ) && 1 === (int) $in['created'] && '2027-01-22' === $store->order( $cid )['sale_date'], json_encode( $in ) );
check( '… the answer says so, after what the check-in did', false !== strpos( $in['message'], 'Ready to ship: Order ' ) && false !== strpos( $in['message'], 'is ready to ship 01-22-27 (was not set).' ) && 0 === strpos( $in['message'], '1 group checked in' ), $in['message'] );
check( '… and the Health log has its line', 1 === count( $logged ) && false !== strpos( $logged[0], 'not set → 01-22-27' ) );
$nonce_old = Admin_Workbook::checkin_request( $store, $store->order( $cid ), array( 'sale' => array( 'date' => '2027-01-29', 'nonce' => 'stale' ) ), $today, $settings, 7 );
check( 'with a nonce that is not the card\'s: the day is not saved, and the answer says why (before the reload)', '2027-01-22' === $store->order( $cid )['sale_date'] && false !== strpos( $nonce_old['message'], 'The Ready to ship day you typed was not saved: This form has expired.' ) );
$none = Admin_Workbook::checkin_request( $store, $store->order( $cid ), array(), $today, $settings, 7 );
check( 'a check-in with no day typed (the page sends none): as before, nothing said about it', false === strpos( $none['message'], 'Ready to ship' ) && '2027-01-22' === $store->order( $cid )['sale_date'] );
$crjs = (string) file_get_contents( dirname( __DIR__ ) . '/js/clean-room-admin.js' );
check( 'the page sends the day typed with Check in, as Add lines does', (bool) preg_match( "/var day = saleTyped\\(\\);\\s*if \\(day\\) \\{\\s*post\\.sale = day;[\\s\\S]{0,200}\\$\\.post\\(ajaxUrl\\(\\), post\\)/", $crjs ) && (bool) preg_match( "/function saleTyped\\(\\) \\{[\\s\\S]{0,200}String\\(sale\\.value \\|\\| ''\\) !== String\\(sale\\.defaultValue \\|\\| ''\\)[\\s\\S]{0,80}return \\{ date: String\\(sale\\.value \\|\\| ''\\), nonce: String\\(saleNonce\\) \\};/", $crjs ) );

$oi = (string) file_get_contents( dirname( __DIR__ ) . '/js/order-import.js' );
check( 'the page sends the day only when it was changed on the page, with the card\'s own nonce', (bool) preg_match( "/String\\(sale\\.value \\|\\| ''\\) !== String\\(sale\\.defaultValue \\|\\| ''\\)[\\s\\S]{0,120}extra\\.sale = \\{ date: String\\(sale\\.value \\|\\| ''\\), nonce: String\\(saleNonce\\) \\}/", $oi ) && false !== strpos( $oi, "$('#fh-cr-sale-form').find('[name=\"_wpnonce\"]').val()" ) );

fh_finish();
