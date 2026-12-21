<?php
/**
 * Public store — the edge of the public facts, on the in-memory
 * Fake_Store with the real Replay: a group checked in, moved into a clean
 * tank and given a sale date reads "released" with its two days; what is
 * stored holds nothing private; the shop's read (Clean_Room::public_facts())
 * is null with the switch off, the section off, for a variation and once
 * the last full pass is three days old, and runs no query; an answer that
 * changed is saved, announced and purged — one that did not, neither; a
 * stock change in wp-admin is worked out at shutdown, the same in a
 * shopper's request only waits; a layout change puts every product on
 * the waiting list; the purge's ten-minute limit puts a clear off, never
 * an urgent one; the daily pass at 00:10 site time; the fish order's "Goes
 * on sale" fires its action and re-works that order's products; the sale
 * date save's Coming Soon reminder; the layout writes' action.
 *
 * "Today" is 11-28-26 (America/Chicago). Every fish, date and marker is
 * invented.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/public-store-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/fake-wp-extra.php';

use FisHotel\Misc\Page_Purge;
use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Admin_Workbook;
use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Orders;
use FisHotel\Misc\Sections\Clean_Room\Public_Facts;
use FisHotel\Misc\Sections\Clean_Room\Public_Store;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

// The shop is there (so held fish are known), with no open orders.
function wc_get_orders( $args = array() ) {
	return array();
}
function wc_get_order( $id = 0 ) {
	return null;
}

$GLOBALS['fh_now'] = '2026-11-28 12:00:00';
$today             = '2026-11-28';
$now               = ( new DateTimeImmutable( '2026-11-28 12:00:00', new DateTimeZone( 'America/Chicago' ) ) )->getTimestamp();
update_option( Clean_Room::OPTION_KEY, array_merge( Settings::DEFAULTS, array( 'public_dates' => true ) ) );
$settings = Settings::get();

$GLOBALS['fh_post_types'] = array( 501 => 'product', 502 => 'product', 503 => 'product', 601 => 'product_variation' );
$GLOBALS['fh_titles']     = array( 501 => 'Moonlit Test Chromis', 502 => 'Dusky Test Goby', 503 => 'Sunset Test Wrasse' );

$store = new Fake_Store( array( 501 => 'Moonlit Test Chromis', 502 => 'Dusky Test Goby', 503 => 'Sunset Test Wrasse' ) );
$spa   = $store->tank_by_number( 521 );
$clean = $store->tank_by_number( 121 );

/**
 * A group checked in to the Spa on $in, moved into a clean tank on $moved,
 * with its own sale date $sale; marker strings in every private field.
 */
function fh_ps_group( $store, $product_id, $in, $moved, $sale, $qty = 3 ) {
	global $spa, $clean, $today, $settings;
	$id = $store->create_stay(
		array(
			'product_id' => $product_id,
			'species'    => $GLOBALS['fh_titles'][ $product_id ],
			'tank_id'    => $spa['id'],
			'supplier'   => 'MARKER-SUPPLIER',
			'order_ref'  => 'MARKER-REF-77',
			'notes'      => 'MARKER-NOTE',
			'landed_cost' => 41.37,
		)
	);
	$store->record_event( $id, array( 'type' => 'arrival', 'qty' => $qty, 'to_tank_id' => $spa['id'], 'event_at' => Store::site_noon_utc( $in ) ), $today, $settings );
	if ( null !== $moved ) {
		$store->record_event( $id, array( 'type' => 'move', 'from_tank_id' => $spa['id'], 'to_tank_id' => $clean['id'], 'event_at' => Store::site_noon_utc( $moved ) ), $today, $settings );
	}
	if ( null !== $sale ) {
		$store->record_event( $id, array( 'type' => 'note', 'note' => Replay::NOTE_SALE_READY . $sale, 'event_at' => Store::site_noon_utc( $in ) ), $today, $settings );
	}
	return $id;
}

$one_size = static function ( $stock ) {
	return array(
		'all'   => $stock,
		'sizes' => array(),
		'keys'  => array(),
	);
};

/* ------------------------------------------------------------------ */
echo "1. The real Replay: checked in, moved into a clean tank, a sale date\n";

$g1    = fh_ps_group( $store, 501, '2026-10-30', '2026-11-13', '2026-11-27' );
$stay  = $store->stay( $g1, $today, $settings );
check( 'the move into a clean tank cleared the group on 11-13-26 (the first day of observation)', 'cleared' === $stay['status'] && '2026-11-13' === $stay['cleared_date'] && '2026-10-30' === $stay['checkin_date'], json_encode( array( $stay['status'], $stay['cleared_date'], $stay['checkin_date'] ) ) );
$built = Public_Store::work( $store, 501, $settings, $today, $now, $one_size( 3 ) );
check_same( 'released: checked in 10-30-26, released 11-27-26 (the sale date, not the cleared date)', array( 'state' => 'released', 'checkin_from' => '2026-10-30', 'checkin_to' => '2026-10-30', 'release_from' => '2026-11-27', 'release_to' => '2026-11-27' ), $built['facts']['all'] );

/* ------------------------------------------------------------------ */
echo "43. Saved, announced and purged only when the answer changed\n";

fh_hook_breeze();
$announced = array();
add_action(
	Public_Store::CHANGED_ACTION,
	static function ( $id ) use ( &$announced ) {
		$announced[] = $id;
	}
);
$changed = Public_Store::rework( array( 501 ), array( 'store' => $store, 'today' => $today, 'now' => $now, 'shop' => array( 501 => $one_size( 3 ) ), 'day' => $today ) );
check_same( 'a new answer: saved, the action fired, the product purged', array( array( 501 ), array( 501 ), array( 501 ), 1 ), array( $changed, $announced, $GLOBALS['fh_purged']['transients'], $GLOBALS['fh_purged']['breeze'] ) );
$stored = get_option( Public_Store::OPTION );
check_same( 'the option: day and facts, nothing else', array( 'day', 'facts' ), array_keys( $stored ) );
$text = json_encode( $stored );
$bad  = array();
foreach ( array( 'MARKER', '121', '521', 'Moonlit', '41.37', 'stay', 'qty', 'tank', 'supplier', 'reason', 'cleared', 'sale_ready', 'Spa', 'Clean Room' ) as $needle ) {
	if ( false !== stripos( $text, $needle ) ) {
		$bad[] = $needle;
	}
}
check_same( 'nothing private in what is stored', array(), $bad );
$changed = Public_Store::rework( array( 501 ), array( 'store' => $store, 'today' => $today, 'now' => $now + 60, 'shop' => array( 501 => $one_size( 3 ) ) ) );
check_same( 'the same answer again: nothing saved, announced or purged', array( array(), array( 501 ), 1, 1 ), array( $changed, $announced, $GLOBALS['fh_purged']['breeze'], count( $GLOBALS['fh_purged']['transients'] ) ) );

/* ------------------------------------------------------------------ */
echo "41. The shop's read\n";

$ref = new ReflectionProperty( Clean_Room::class, 'booted' );
$ref->setAccessible( true );
$ref->setValue( null, true );
global $wpdb;
$wpdb = new Fh_No_Query_Db();
$read = fishotel_cleanroom_public_facts( 501 );
check_same( 'switched on, section on: the stored answer — and no query ran ($wpdb throws on any)', 'released', $read['all']['state'] ?? null );
check_same( 'the filter gives the same answer', $read, Clean_Room::filter_public_facts( null, 501 ) );
check_same( 'a variation id: null', null, fishotel_cleanroom_public_facts( 601 ) );
check_same( 'a product with nothing stored: null', null, fishotel_cleanroom_public_facts( 502 ) );
update_option( Clean_Room::OPTION_KEY, array_merge( Settings::DEFAULTS, array( 'public_dates' => false ) ) );
check_same( 'switch off: null', null, fishotel_cleanroom_public_facts( 501 ) );
check_same( 'the switch is off after the update (its default)', false, Settings::DEFAULTS['public_dates'] );
update_option( Clean_Room::OPTION_KEY, array_merge( Settings::DEFAULTS, array( 'public_dates' => true ) ) );
$ref->setValue( null, false );
check_same( 'section off: null', null, fishotel_cleanroom_public_facts( 501 ) );
$ref->setValue( null, true );
$old_day           = $stored;
$old_day['day']    = '2026-11-25';
update_option( Public_Store::OPTION, $old_day );
check_same( 'the last full pass three days old: null', null, fishotel_cleanroom_public_facts( 501 ) );
$old_day['day'] = '2026-11-26';
update_option( Public_Store::OPTION, $old_day );
check_same( '… two days old: still read', 'released', fishotel_cleanroom_public_facts( 501 )['all']['state'] ?? null );
$broken                            = $stored;
$broken['facts'][501]['all']['state'] = 'done';
update_option( Public_Store::OPTION, $broken );
check_same( 'a stored state that is not one of the five: null', null, fishotel_cleanroom_public_facts( 501 ) );
$extra                                  = $stored;
$extra['facts'][501]['all']['tank']     = 'MARKER-TANK';
$extra['facts'][501]['note']            = 'MARKER-NOTE';
update_option( Public_Store::OPTION, $extra );
check( 'a key that is not allowed never comes out of the read', false === strpos( json_encode( fishotel_cleanroom_public_facts( 501 ) ), 'MARKER' ) );
update_option( Public_Store::OPTION, $stored );
$wpdb = null;
check_same( 'fishotel_cleanroom_size_key(): the Clean Room\'s slug', array( '2-3-5', 'medium' ), array( fishotel_cleanroom_size_key( '2 - 3.5"' ), fishotel_cleanroom_size_key( 'Medium' ) ) );
$ref->setValue( null, false );

/* ------------------------------------------------------------------ */
echo "44. Where a re-work happens\n";

Public_Store::$store = $store;
Public_Store::register( $settings ); // As the section's boot, with the switch on.
Public_Store::reset();
update_option( Public_Store::WAIT_OPTION, array() );
$GLOBALS['fh_request'] = array_merge( $GLOBALS['fh_request'], array( 'admin' => true, 'ajax' => false, 'cron' => false ) );
$variation             = new class() {
	public function get_id() {
		return 601;
	}
	public function get_parent_id() {
		return 502;
	}
};
Public_Store::on_stock( $variation );
check_same( 'woocommerce_variation_set_stock in wp-admin: the parent is collected for shutdown', array( 502 => true ), Public_Store::pending()['products'] );
check( '… and shutdown is hooked', ! empty( $GLOBALS['fh_actions']['shutdown'] ) );
Public_Store::reset();
$GLOBALS['fh_request']['admin'] = false;
Public_Store::on_stock( $variation );
check_same( 'the same in a shopper\'s request: nothing collected, the product waits', array( array(), array( 502 ) ), array( Public_Store::pending()['products'], get_option( Public_Store::WAIT_OPTION ) ) );
Public_Store::on_event( $g1 );
check_same( 'a group\'s event in a shopper\'s request: looked up by the next pass, no query now', array( array(), array( $g1 ) ), array( Public_Store::pending()['stays'], get_option( Public_Store::LATER_OPTION )['stays'] ?? null ) );
update_option( Public_Store::LATER_OPTION, array() );
$GLOBALS['fh_request'] = array_merge( $GLOBALS['fh_request'], array( 'admin' => true, 'ajax' => true, 'logged_in' => false ) );
check( 'an AJAX call of a visitor who is not logged in is not the back office', ! Public_Store::back_office() );
$GLOBALS['fh_request'] = array_merge( $GLOBALS['fh_request'], array( 'admin' => true, 'ajax' => false, 'logged_in' => true ) );
update_option( Public_Store::WAIT_OPTION, array() );
$GLOBALS['fh_cron'] = array();
$g2                 = fh_ps_group( $store, 502, '2026-11-01', '2026-11-15', '2026-11-29' );
Public_Store::on_layout();
check_same( 'a building\'s area changed (the layout action): every product with an open group waits', array( 501, 502 ), get_option( Public_Store::WAIT_OPTION ) );
check_same( '… and a pass runs a minute later', 1, count( fh_cron_find( Public_Store::SOON_HOOK ) ) );
Public_Store::reset();
Public_Store::on_event( $g2 );
Public_Store::on_stay_fields( $g1, 501, 503 );
check_same( 'an event and a group moved to another product: the group, the old and the new product collected', array( array( $g2 => true, $g1 => true ), array( 501 => true, 503 => true ) ), array( Public_Store::pending()['stays'], Public_Store::pending()['products'] ) );
Public_Store::reset();
$store->update_stay_fields( $g1, array( 'product_id' => 503 ) );
check_same( 'the store\'s update_stay_fields() announces the product before and after', array( 501 => true, 503 => true ), Public_Store::pending()['products'] );
$store->update_stay_fields( $g1, array( 'product_id' => 501 ) );
Public_Store::reset();

/* ------------------------------------------------------------------ */
echo "45. The ten-minute limit\n";

$GLOBALS['fh_cron']    = array();
$GLOBALS['fh_purged']  = array( 'transients' => array(), 'breeze' => 0, 'varnish' => 0 );
update_option( Page_Purge::LAST_OPTION, 0 );
check_same( 'a first clear runs (Breeze and Varnish through it)', array( 'cleared', 1, 1 ), array( Page_Purge::product( 501, false, $now ), $GLOBALS['fh_purged']['breeze'], $GLOBALS['fh_purged']['varnish'] ) );
check_same( 'a clear four minutes later is put off — one event at the end of the ten minutes', array( 'deferred', 1, array( $now + 601 ) ), array( Page_Purge::product( 502, false, $now + 240 ), $GLOBALS['fh_purged']['breeze'], array_column( fh_cron_find( Page_Purge::DEFERRED_HOOK ), 'ts' ) ) );
check_same( 'a third one inside them: still one event, never dropped', array( 'deferred', 1 ), array( Page_Purge::product( 503, false, $now + 300 ), count( fh_cron_find( Page_Purge::DEFERRED_HOOK ) ) ) );
check_same( 'an urgent clear (the Coming Soon moment) inside them runs at once', array( 'cleared', 2 ), array( Page_Purge::product( 501, true, $now + 310 ), $GLOBALS['fh_purged']['breeze'] ) );
Page_Purge::run_deferred();
check_same( 'the put-off clear runs when its event comes', 3, $GLOBALS['fh_purged']['breeze'] );
$GLOBALS['fh_actions']['breeze_clear_all_cache'] = array();
$GLOBALS['fh_actions']['breeze_clear_varnish']   = array();
check_same( 'no page cache on the site: the product caches only', 'none', Page_Purge::product( 501, false, $now + 9999 ) );

/* ------------------------------------------------------------------ */
echo "61. The daily pass at 00:10 site time\n";

$GLOBALS['fh_cron'] = array();
Public_Store::schedule();
$daily = fh_cron_find( Public_Store::DAILY_HOOK );
$at    = ( new DateTimeImmutable( '@' . ( $daily[0]['ts'] ?? 0 ) ) )->setTimezone( new DateTimeZone( 'America/Chicago' ) );
check_same( 'scheduled daily at 00:10 site time, and an hourly pass', array( 'daily', '00:10', 1 ), array( $daily[0]['recurrence'] ?? '', $at->format( 'H:i' ), count( fh_cron_find( Public_Store::HOURLY_HOOK ) ) ) );
check_same( 'the next 00:10 after 00:10:00 exactly is the next day\'s', '2026-11-29 00:10', ( new DateTimeImmutable( '@' . Public_Store::next_ten_past_midnight( ( new DateTimeImmutable( '2026-11-28 00:10:00', new DateTimeZone( 'America/Chicago' ) ) )->getTimestamp() ) ) )->setTimezone( new DateTimeZone( 'America/Chicago' ) )->format( 'Y-m-d H:i' ) );
$sized = fh_ps_group( $store, 503, '2026-10-20', '2026-11-04', '2026-11-20' );
$store->update_stay_fields( $sized, array( 'size_slug' => '2-3', 'size_label' => '2–3"' ) );
Public_Store::reset();
update_option( Public_Store::WAIT_OPTION, array( 777 ) );
$GLOBALS['fh_post_types'][777] = 'product';
$stored_before                  = get_option( Public_Store::OPTION );
$stored_before['facts'][888]    = Public_Facts::facts( Public_Facts::answer( 'mixed' ), array(), false );
$stored_before['day']           = '2026-11-20';
update_option( Public_Store::OPTION, $stored_before );
$GLOBALS['fh_now'] = '2026-11-29 00:10:00';
$shops             = array(
	501 => $one_size( 3 ),
	502 => $one_size( 3 ),
	503 => array( 'all' => 3, 'sizes' => array( '2-3' => 3, '1-2' => 0 ), 'keys' => array( '1-2', '2-3' ) ),
	777 => null,
	888 => null,
);
$changed = Public_Store::daily( array( 'store' => $store, 'today' => '2026-11-29', 'now' => $now + 12 * HOUR_IN_SECONDS, 'shop' => $shops ) );
$after   = get_option( Public_Store::OPTION );
check_same( 'every product with an open group or a stored answer or waiting is worked out; the day is written', array( '2026-11-29', array( 501, 502, 503 ) ), array( $after['day'], ( function ( $keys ) { sort( $keys ); return $keys; } )( array_keys( $after['facts'] ) ) ) );
check_same( '… 502 released on its sale date (11-29-26): the day it flips; 888 (no group any more) dropped', array( 'released', '2026-11-29', false ), array( $after['facts'][502]['all']['state'], $after['facts'][502]['all']['release_to'], isset( $after['facts'][888] ) ) );
check_same( '… every answer of every size', array( '2-3' ), array_keys( $after['facts'][503]['sizes'] ) );
check_same( '… the waiting list is empty after it', array(), get_option( Public_Store::WAIT_OPTION ) );
$GLOBALS['fh_now'] = '2026-11-28 12:00:00';

/* ------------------------------------------------------------------ */
echo "62. The fish order's \"Goes on sale\"\n";

$GLOBALS['fh_user_caps'][ Clean_Room::CAPABILITY ] = array( 1 );
$GLOBALS['fh_current_user']                       = 1;
$order_id = $store->save_order( Orders::normalize_order( array( 'ref' => '2026-41', 'supplier' => 'Test Supplier One', 'received_date' => '2026-11-07', 'status' => 'ordered' ) ) );
$store->save_order_lines( $order_id, Orders::normalize_lines( array( array( 'species' => 'Sunset Test Wrasse', 'qty_ordered' => 4, 'qty_received' => 4, 'product_id' => 503 ) ) ) );
$checked = Orders::check_in( $store, $store->order( $order_id ), '2026-11-07', $settings, array( 'actor_id' => 1 ) );
foreach ( array_column( $checked['created'], 'stay_id' ) as $sid ) {
	$store->update_stay_fields( $sid, array( 'product_id' => 503 ) );
}
$fired = array();
add_action(
	Public_Store::SALE_DATE_ACTION,
	static function ( $id ) use ( &$fired ) {
		$fired[] = $id;
	}
);
Public_Store::reset();
// The invented Coming Soon moment is years ahead: the reminder is only for a moment still to come, and the
// code asks the real clock (a moment in 2026 stopped being "to come" on 12-05-26 and failed this test; one
// written as 2037 would stop on 12-05-37). So it is 5 December, 9:00 AM shop time, eleven years from now.
$cs_year = (int) ( new DateTimeImmutable( 'now', new DateTimeZone( 'America/Chicago' ) ) )->format( 'Y' ) + 11;
$cs_ends = ( new DateTimeImmutable( $cs_year . '-12-05 09:00:00', new DateTimeZone( 'America/Chicago' ) ) )->format( 'D m-d-y g:i A' ); // As the sentence shows it, e.g. "Sat 12-05-37 9:00 AM".
$GLOBALS['fh_meta'][503][ Public_Facts::RELEASE_META ] = ( new DateTimeImmutable( $cs_year . '-12-05 09:00:00', new DateTimeZone( 'America/Chicago' ) ) )->getTimestamp();
$out = Admin_Workbook::sale_date_request( $store, array( 'order_id' => $order_id, '_wpnonce' => wp_create_nonce( Admin_Workbook::NONCE_SALE_DATE . $order_id ), 'op' => 'save', 'sale_date' => $cs_year . '-12-08' ), $cs_year . '-11-28' );
check_same( 'saved: the action fired with the fish order', array( true, array( $order_id ) ), array( $out['ok'], $fired ) );
check_same( '… and that order is collected: its products are worked out at shutdown', array( $order_id => true ), Public_Store::pending()['orders'] );
check_same( '… its product among them', array( 503 ), Public_Store::products_of( $store, Public_Store::pending() ) );

/* ------------------------------------------------------------------ */
echo "72. The Coming Soon reminder on a sale-date save\n";

check_contains( 'a batch date on another day than the moment: the sentence is added', 'The Coming Soon countdown of Sunset Test Wrasse still ends ' . $cs_ends . ': press Coming Soon on the Fish groups tab (Systems) to move it. Until you do, the shop starts selling it then, before its Ready to ship day.', $out['message'] );
$out = Admin_Workbook::sale_date_request( $store, array( 'order_id' => $order_id, '_wpnonce' => wp_create_nonce( Admin_Workbook::NONCE_SALE_DATE . $order_id ), 'op' => 'save', 'sale_date' => $cs_year . '-12-05' ), $cs_year . '-11-28' );
check( 'the same day as the moment: nothing added', $out['ok'] && false === strpos( $out['message'], 'Coming Soon' ), $out['message'] );
$out = Admin_Workbook::sale_date_request( $store, array( 'order_id' => $order_id, '_wpnonce' => wp_create_nonce( Admin_Workbook::NONCE_SALE_DATE . $order_id ), 'op' => 'clear' ), $cs_year . '-11-28' );
check( 'cleared: nothing added', $out['ok'] && false === strpos( $out['message'], 'Coming Soon' ), $out['message'] );
$own = array_column( $checked['created'], 'stay_id' )[0];
$store->record_event( $own, array( 'type' => 'note', 'note' => Replay::NOTE_SALE_READY . $cs_year . '-12-09', 'event_at' => gmdate( 'Y-m-d H:i:s' ) ), $today, $settings );
check_contains( 'the product box\'s save: a group\'s own date on another day adds it', 'still ends ' . $cs_ends, Admin::sale_reminder( $store, 503, array( $own ), $today ) );
$store->record_event( $own, array( 'type' => 'note', 'note' => Replay::NOTE_SALE_READY . $cs_year . '-12-05', 'event_at' => gmdate( 'Y-m-d H:i:s' ) ), $today, $settings );
check_same( '… the same day: nothing', '', Admin::sale_reminder( $store, 503, array( $own ), $today ) );
check_same( 'a moment that passed: nothing to remind', '', Public_Facts::moment_mismatch_note( array( 503 ), $cs_year . '-12-08', ( new DateTimeImmutable( $cs_year . '-12-06 09:00:00', new DateTimeZone( 'America/Chicago' ) ) )->getTimestamp() ) );
check_same( 'it works with the switch off (it only reminds)', true, ( function () {
	update_option( Clean_Room::OPTION_KEY, array_merge( Settings::DEFAULTS, array( 'public_dates' => false ) ) );
	$note = Public_Facts::moment_mismatch_note( array( 503 ), '2026-12-08', ( new DateTimeImmutable( '2026-11-28 12:00:00', new DateTimeZone( 'America/Chicago' ) ) )->getTimestamp() );
	update_option( Clean_Room::OPTION_KEY, array_merge( Settings::DEFAULTS, array( 'public_dates' => true ) ) );
	return '' !== $note;
} )() );
$src = file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/class-front-desk.php' ) . file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/class-admin.php' );
check( 'the phone\'s Dates and the Stays "Sale date…" add it too', 2 === substr_count( $src, 'Public_Facts::moment_mismatch_note( array( (int) $stay[\'product_id\'] ), $effective )' ) );

/* ------------------------------------------------------------------ */
echo "73. The layout writes tell the fish pages\n";

check( 'a tank saved with a changed building: changed', Store::layout_differs( array( 'building_id' => 1, 'status' => 'active' ), array( 'building_id' => 5, 'status' => 'active' ), array( 'building_id', 'status' ) ) );
check( 'a changed status: changed', Store::layout_differs( array( 'building_id' => 1, 'status' => 'active' ), array( 'building_id' => 1, 'status' => 'offline' ), array( 'building_id', 'status' ) ) );
check( 'neither changed (a new size label only): not changed', ! Store::layout_differs( array( 'building_id' => 1, 'status' => 'active', 'size_label' => 'a' ), array( 'building_id' => 1, 'status' => 'active', 'size_label' => 'b' ), array( 'building_id', 'status' ) ) );
check( 'a building switched between Spa and clean: changed', Store::layout_differs( array( 'area' => 'spa', 'status' => 'active' ), array( 'area' => 'clean', 'status' => 'active' ), array( 'area', 'status' ) ) );
$store_src = file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/class-store.php' );
$body      = static function ( $name ) use ( $store_src ) {
	$start = strpos( $store_src, 'public function ' . $name . '(' );
	$end   = strpos( $store_src, "\n\t}\n", $start );
	return substr( $store_src, $start, $end - $start );
};
check( 'save_tank() fires it on a changed building_id or status', false !== strpos( $body( 'save_tank' ), "self::layout_differs( \$old, \$data, array( 'building_id', 'status' ) )" ) && false !== strpos( $body( 'save_tank' ), 'self::layout_changed()' ) );
check( 'save_building() on a changed area or status', false !== strpos( $body( 'save_building' ), "array( 'area', 'status' )" ) && false !== strpos( $body( 'save_building' ), 'self::layout_changed()' ) );
check( 'a temporary tank set up, and taken down', false !== strpos( $body( 'insert_setup' ), 'self::layout_changed()' ) && false !== strpos( $body( 'close_setup' ), 'self::layout_changed()' ) );
check( 'update_stay_fields() fires the stay action after its try / finally, with the product read before', false !== strpos( $body( 'update_stay_fields' ), "do_action( 'fishotel_cleanroom_stay_fields_updated', (int) \$stay_id, \$old_product, \$new_product )" ) && strpos( $body( 'update_stay_fields' ), 'SELECT product_id' ) < strpos( $body( 'update_stay_fields' ), '$wpdb->update(' ) );
check( 'the old facts: product_facts() still reads facts_from_stays(), over the product\'s groups placed (a temporary tank as what it is set up as)', false !== strpos( $store_src, '$stays = $this->stays_for_product( $product_id, $today, $settings );' ) && false !== strpos( $store_src, 'return self::facts_from_stays( $stays );' ) );

/* ------------------------------------------------------------------ */
echo "The theme never needs the old facts\n";

$cr = file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/class-clean-room.php' );
check( 'the public function reads the stored answer only (Public_Store::read)', false !== strpos( $cr, 'return Public_Store::read( $product_id, self::today() );' ) );
$ps = file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/class-public-store.php' );
$read_body = substr( $ps, strpos( $ps, 'public static function read(' ), strpos( $ps, 'private static function store()' ) - strpos( $ps, 'public static function read(' ) );
check( 'read() touches no store, no $wpdb, no Reserve', false === strpos( $read_body, 'Store' ) && false === strpos( $read_body, 'wpdb' ) && false === strpos( $read_body, 'Reserve' ) );

fh_finish();
