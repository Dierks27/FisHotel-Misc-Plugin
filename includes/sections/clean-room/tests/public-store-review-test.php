<?php
/**
 * Public store — what the reviews of the real quarantine dates found,
 * pinned: two re-works at once never let the older answer win; a pass
 * that dies halfway loses none of its waiting products; switching
 * "Show real quarantine dates on fish pages" off and on, the section
 * off and on, and other plugin files in place (a rollback and back) set
 * the stored answers aside until a fresh full pass, and switching off
 * clears the page cache at once; a pass that ran while the answers were
 * set aside does not vouch for them; a building switched between Spa and
 * clean does not turn an old move back into a QT tank into clean water;
 * 200 open groups or more give no answer; the owner's line says the
 * usual box for a sold-out fish and with backorders on, and the "dates
 * differ" warning says what the shop will do.
 *
 * "Today" is 11-28-26 (America/Chicago). Every fish, date and marker is
 * invented.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/public-store-review-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/fake-wp-extra.php';

use FisHotel\Misc\Page_Purge;
use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Public_Facts;
use FisHotel\Misc\Sections\Clean_Room\Public_Store;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

function wc_get_orders( $args = array() ) {
	return array();
}
function wc_get_order( $id = 0 ) {
	return null;
}
// A one-size fish with 3 in stock; a callback can run while a pass reads it (see R2).
$GLOBALS['fh_rv_on_product'] = array();
function wc_get_product( $id = 0 ) {
	if ( isset( $GLOBALS['fh_rv_on_product'][ (int) $id ] ) ) {
		$then = $GLOBALS['fh_rv_on_product'][ (int) $id ];
		unset( $GLOBALS['fh_rv_on_product'][ (int) $id ] );
		$then();
	}
	return new class( (int) $id ) {
		private $id;
		public function __construct( $id ) {
			$this->id = $id;
		}
		public function get_id() {
			return $this->id;
		}
		public function get_parent_id() {
			return 0;
		}
		public function is_type( $type ) {
			return 'simple' === $type;
		}
		public function managing_stock() {
			return true;
		}
		public function get_stock_quantity() {
			return 3;
		}
	};
}

/**
 * A Fake_Store that runs a callback once, while a pass reads one product
 * (another request, at that very moment).
 */
class Fh_Review_Store extends Fake_Store {
	public $when = 0;
	public $then = null;
	public function stays_for_product( $product_id, $today, array $settings ) {
		if ( (int) $product_id === $this->when && is_callable( $this->then ) ) {
			$then       = $this->then;
			$this->then = null;
			$then();
		}
		return parent::stays_for_product( $product_id, $today, $settings );
	}
}

$GLOBALS['fh_now'] = '2026-11-28 12:00:00';
$today             = '2026-11-28';
$tz                = new DateTimeZone( 'America/Chicago' );
$now               = ( new DateTimeImmutable( '2026-11-28 12:00:00', $tz ) )->getTimestamp();
update_option( Clean_Room::OPTION_KEY, array_merge( Settings::DEFAULTS, array( 'public_dates' => true ) ) );
$settings = Settings::get();

$GLOBALS['fh_post_types'] = array( 501 => 'product', 502 => 'product', 503 => 'product', 504 => 'product', 505 => 'product' );
$GLOBALS['fh_titles']     = array( 501 => 'Moonlit Test Chromis', 502 => 'Dusky Test Goby', 503 => 'Sunset Test Wrasse', 504 => 'Amber Test Dottyback', 505 => 'Slate Test Blenny' );

$store = new Fh_Review_Store( $GLOBALS['fh_titles'] );
$spa   = $store->tank_by_number( 521 );
$spa2  = $store->tank_by_number( 621 );
$clean = $store->tank_by_number( 121 );
$one   = static function ( $stock ) {
	return array(
		'all'   => $stock,
		'sizes' => array(),
		'keys'  => array(),
	);
};
$shops = array(
	501 => $one( 3 ),
	502 => $one( 3 ),
	503 => $one( 3 ),
	504 => $one( 3 ),
	505 => $one( 3 ),
);

function fh_rv_group( $store, $product_id, $in, $moved, $sale ) {
	global $spa, $clean, $today, $settings;
	$id = $store->create_stay(
		array(
			'product_id' => $product_id,
			'species'    => $GLOBALS['fh_titles'][ $product_id ],
			'tank_id'    => $spa['id'],
		)
	);
	$store->record_event( $id, array( 'type' => 'arrival', 'qty' => 3, 'to_tank_id' => $spa['id'], 'event_at' => Store::site_noon_utc( $in ) ), $today, $settings );
	$store->record_event( $id, array( 'type' => 'move', 'from_tank_id' => $spa['id'], 'to_tank_id' => $clean['id'], 'event_at' => Store::site_noon_utc( $moved ) ), $today, $settings );
	$store->record_event( $id, array( 'type' => 'note', 'note' => Replay::NOTE_SALE_READY . $sale, 'event_at' => Store::site_noon_utc( $in ) ), $today, $settings );
	return $id;
}
function fh_rv_move( $store, $stay_id, $from, $to, $utc ) {
	global $today, $settings;
	$store->record_event( $stay_id, array( 'type' => 'move', 'from_tank_id' => $from['id'], 'to_tank_id' => $to['id'], 'event_at' => $utc ), $today, $settings );
}
function fh_rv_state( $id ) {
	$stored = get_option( Public_Store::OPTION );
	return $stored['facts'][ $id ]['all']['state'] ?? null;
}
function fh_rv_read( $id ) {
	$ref = new ReflectionProperty( Clean_Room::class, 'booted' );
	$ref->setAccessible( true );
	$ref->setValue( null, true );
	$out = fishotel_cleanroom_public_facts( $id );
	$ref->setValue( null, false );
	return $out['all']['state'] ?? null;
}

$g1 = fh_rv_group( $store, 501, '2026-10-30', '2026-11-13', '2026-11-27' );
$g2 = fh_rv_group( $store, 502, '2026-10-30', '2026-11-13', '2026-11-27' );
$g4 = fh_rv_group( $store, 504, '2026-10-30', '2026-11-13', '2026-11-27' );
$g5 = fh_rv_group( $store, 505, '2026-10-30', '2026-11-13', '2026-11-27' );
Public_Store::$store       = $store;
Public_Store::$files_stamp = 'files-A';
fh_hook_breeze();
Public_Store::rework( array( 501, 502 ), array( 'store' => $store, 'today' => $today, 'now' => $now, 'shop' => $shops, 'day' => $today, 'purge' => false ) );
check_same( 'set-up: both released, the day written', array( 'released', 'released', $today ), array( fh_rv_state( 501 ), fh_rv_state( 502 ), get_option( Public_Store::OPTION )['day'] ) );

/* ------------------------------------------------------------------ */
echo "R1. Two re-works at once: the older answer never wins\n";

// The 00:10 pass works 501 out (released), then — while it reads 502 — a Move on the phone puts 501's
// group back into a QT tank and that request saves 501 as in_quarantine. The pass then writes.
$store->when = 502;
$store->then = static function () use ( $store, $g1, $clean, $spa, $today, $now, $shops ) {
	fh_rv_move( $store, $g1, $clean, $spa, gmdate( 'Y-m-d H:i:s', $now ) );
	Public_Store::rework( array( 501 ), array( 'store' => $store, 'today' => $today, 'now' => $now, 'shop' => $shops ) );
};
$before_inner = fh_rv_state( 501 );
Public_Store::rework( array( 501, 502 ), array( 'store' => $store, 'today' => $today, 'now' => $now, 'shop' => $shops, 'day' => $today ) );
check_same( 'the Move request saved in_quarantine during the pass; the pass did not write its older "released" over it', array( 'released', 'in_quarantine' ), array( $before_inner, fh_rv_state( 501 ) ) );
check_same( '… and the other product the pass worked out is kept', 'released', fh_rv_state( 502 ) );
$src = file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/class-public-store.php' );
check( 'the write is done under a database lock, on the option read again', false !== strpos( $src, "self::lock( 'facts' )" ) && false !== strpos( $src, 'self::stored( true )' ) );

/* ------------------------------------------------------------------ */
echo "R2. A pass that dies halfway loses none of its waiting products\n";

update_option( Public_Store::WAIT_OPTION, array( 501, 502 ) );
update_option( Public_Store::BUSY_OPTION, array() );
$seen                                = null;
$GLOBALS['fh_rv_on_product'][502] = static function () use ( &$seen ) {
	// What a process killed right here would leave behind.
	$seen = array( get_option( Public_Store::WAIT_OPTION ), array_keys( (array) get_option( Public_Store::BUSY_OPTION ) ) );
};
Public_Store::hourly();
check_same( 'in the middle of the hourly pass both products are still kept (on the busy list)', array( array(), array( 501, 502 ) ), $seen );
check_same( '… once the pass saved, the busy list is empty', array( array(), array() ), array( get_option( Public_Store::WAIT_OPTION ), get_option( Public_Store::BUSY_OPTION ) ) );
update_option( Public_Store::BUSY_OPTION, array( 501 => time() - 3600 ) );
check_same( 'a pass that died an hour ago: the next pass puts its products back and works them out', array( 501 ), Public_Store::recover() );
check_same( '… they wait again', array( 501 ), get_option( Public_Store::WAIT_OPTION ) );
update_option( Public_Store::BUSY_OPTION, array( 502 => time() - 60 ) );
check_same( 'a pass still running (a minute ago): left alone', array(), Public_Store::recover() );
update_option( Public_Store::BUSY_OPTION, array() );
update_option( Public_Store::WAIT_OPTION, array() );
update_option( Public_Store::LATER_OPTION, array( 'stays' => array( $g1 ) ) );
$seen                                = null;
$GLOBALS['fh_rv_on_product'][501] = static function () use ( &$seen ) {
	$seen = array( get_option( Public_Store::LATER_OPTION ), array_keys( (array) get_option( Public_Store::BUSY_OPTION ) ) );
};
Public_Store::hourly();
check_same( 'a group a shopper\'s request touched: it comes off the "later" list only once its product is kept for the pass', array( array(), array( 501 ) ), $seen );
$src = file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/class-public-store.php' );
check( '… (its product waits first, then the group comes off)', strpos( $src, 'self::wait( self::products_of( self::store(), $later ) );' ) < strpos( $src, 'self::forget_later( $later ); // Only once its products wait.' ) );
check_same( '… then it comes off', array(), get_option( Public_Store::LATER_OPTION ) );

/* ------------------------------------------------------------------ */
echo "R3. The switch off and on: set aside until a fresh pass; off clears the cache now\n";

Public_Store::rework( array( 504, 505 ), array( 'store' => $store, 'today' => $today, 'now' => $now, 'shop' => $shops, 'day' => $today, 'purge' => false ) );
update_option( Page_Purge::LAST_OPTION, time() - 30 ); // A clear 30 s ago: the ten-minute limit is running.
$GLOBALS['fh_purged']['breeze'] = 0;
$GLOBALS['fh_cron']             = array();
$on  = array_merge( Settings::DEFAULTS, array( 'public_dates' => true ) );
$off = array_merge( Settings::DEFAULTS, array( 'public_dates' => false ) );
Public_Store::settings_saved( $on, $off );
check_same( 'switched off: the page cache is cleared at once, inside the ten-minute limit', 1, $GLOBALS['fh_purged']['breeze'] );
check_same( '… and the last full pass is forgotten (the answers are kept, to compare with)', array( '', 'released' ), array( get_option( Public_Store::OPTION )['day'], fh_rv_state( 504 ) ) );
// While the switch is off, 504's group goes back to a QT tank; nothing re-works it.
fh_rv_move( $store, $g4, $clean, $spa, gmdate( 'Y-m-d H:i:s', $now + 120 ) );
update_option( Clean_Room::OPTION_KEY, $on );
Public_Store::settings_saved( $off, $on );
check_same( 'switched on again: nothing is read before the fresh pass (today\'s box), and that pass is due now', array( null, 1 ), array( fh_rv_read( 504 ), count( fh_cron_find( Public_Store::DAILY_HOOK ) ) ) );
check_same( '… switching on clears nothing (the pages show today\'s box until the pass)', 1, $GLOBALS['fh_purged']['breeze'] );
update_option( Page_Purge::LAST_OPTION, 0 );
Public_Store::daily( array( 'store' => $store, 'today' => $today, 'now' => $now + 180, 'shop' => $shops ) );
check_same( 'after the pass: the true answer, read again; the page cache cleared again', array( 'in_quarantine', $today, true ), array( fh_rv_read( 504 ), get_option( Public_Store::OPTION )['day'], $GLOBALS['fh_purged']['breeze'] > 1 ) );

/* ------------------------------------------------------------------ */
echo "R4. Other plugin files in place, or the section off: set aside\n";

Public_Store::daily( array( 'store' => $store, 'today' => $today, 'now' => $now + 300, 'shop' => $shops ) );
Public_Store::register( $settings );
check_same( 'set-up: the files the answers were trusted with', array( 'files-A', 'released' ), array( Public_Store::watch()['files'], fh_rv_read( 505 ) ) );
Public_Store::$files_stamp = 'files-B'; // A rollback to an older version and back: the plugin files were written again.
$GLOBALS['fh_cron']        = array();
Public_Store::register( $settings );
check_same( 'the next request sees other files: nothing is read until a fresh pass, which is due now', array( null, 1, 'files-B' ), array( fh_rv_read( 505 ), count( fh_cron_find( Public_Store::DAILY_HOOK ) ), Public_Store::watch()['files'] ) );
Public_Store::daily( array( 'store' => $store, 'today' => $today, 'now' => $now + 360, 'shop' => $shops ) );
check_same( '… after it, read again', 'released', fh_rv_read( 505 ) );
Clean_Room::boot_disabled();
check_same( 'the section switched off: the gap is noted (once)', true, Public_Store::watch()['gap'] );
Public_Store::register( $settings );
check_same( '… switched back on: set aside until a fresh pass', array( null, false ), array( fh_rv_read( 505 ), Public_Store::watch()['gap'] ) );
Public_Store::daily( array( 'store' => $store, 'today' => $today, 'now' => $now + 420, 'shop' => $shops ) );

/* ------------------------------------------------------------------ */
echo "R5. A pass that ran while the answers were set aside does not vouch for them\n";

$store->when        = 502;
$store->then        = static function () {
	Public_Store::forget( false, false, false ); // The switch went off and on while the pass ran.
};
$GLOBALS['fh_cron'] = array();
Public_Store::daily( array( 'store' => $store, 'today' => $today, 'now' => $now + 480, 'shop' => $shops ) );
check_same( 'its day is not written, and another pass is due now', array( '', 1 ), array( get_option( Public_Store::OPTION )['day'], count( fh_cron_find( Public_Store::DAILY_HOOK ) ) ) );
Public_Store::daily( array( 'store' => $store, 'today' => $today, 'now' => $now + 540, 'shop' => $shops ) );
check_same( '… the next one does', $today, get_option( Public_Store::OPTION )['day'] );

/* ------------------------------------------------------------------ */
echo "R6. A building switched between Spa and clean does not rewrite history\n";

$g3 = fh_rv_group( $store, 503, '2026-10-29', '2026-11-12', '2026-11-27' );
check_same( 'set-up: tank 621 is in a Spa building', 'spa', (string) $spa2['building']['area'] );
fh_rv_move( $store, $g3, $clean, $spa2, Store::site_noon_utc( '2026-11-25' ) ); // Back into a QT tank after it was cleared.
Public_Store::rework( array( 503 ), array( 'store' => $store, 'today' => $today, 'now' => $now, 'shop' => $shops ) );
check_same( 'in Spa tank 621 now: in_quarantine', 'in_quarantine', fh_rv_state( 503 ) );
// The owner switches building 600 to clean (Store::save_building()), today.
$bid = (int) $spa2['building_id'];
$store->buildings[ $bid ]['area'] = 'clean';
foreach ( $store->tanks as $tid => $tank ) {
	if ( (int) $tank['building_id'] === $bid ) {
		$store->tanks[ $tid ]['building']['area'] = 'clean';
		if ( isset( $store->tanks[ $tid ]['building_area'] ) ) {
			$store->tanks[ $tid ]['building_area'] = 'clean';
		}
	}
}
Store::note_layout_change( 'buildings', $bid, gmdate( 'Y-m-d H:i:s', $now ) );
Public_Store::rework( array( 503 ), array( 'store' => $store, 'today' => $today, 'now' => $now, 'shop' => $shops ) );
check_same( 'the move into 621 on 11-25 is read with the layout of then, not today\'s: never "released"', 'mixed', fh_rv_state( 503 ) );
$built = Public_Store::work( $store, 503, $settings, $today, $now, $shops[503] );
check_contains( 'the owner\'s line says why', 'switched between QT and clean', Public_Facts::admin_line( $built, array( 'on' => true, 'tz' => $tz, 'now' => $now ) ) );
check_same( 'the change is remembered (UTC), per building', gmdate( 'Y-m-d H:i:s', $now ), Store::layout_changes()['buildings'][ $bid ] ?? null );
check( 'save_building() and save_tank() remember it when the area, building or status changes', 1 === substr_count( file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/class-store.php' ), "self::note_layout_change( 'buildings', \$id );" ) && 1 === substr_count( file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/class-store.php' ), "self::note_layout_change( 'tanks', \$id );" ) );
$tz_utc = new DateTimeZone( 'UTC' );
$move   = array(
	'type'         => 'move',
	'from_tank_id' => 5,
	'to_tank_id'   => 9,
	'event_at'     => '2026-11-26 18:00:00',
);
check( 'a move made AFTER the change is trusted', ! Public_Facts::relaid_since( '2026-11-12', array( $move ), array( 9 => '2026-11-26 17:00:00' ), $tz_utc ) );
check( 'a move made before it is not', Public_Facts::relaid_since( '2026-11-12', array( $move ), array( 9 => '2026-11-26 19:00:00' ), $tz_utc ) );
check( 'a move before the cleared day is not looked at', ! Public_Facts::relaid_since( '2026-11-27', array( $move ), array( 9 => '2026-11-26 19:00:00' ), $tz_utc ) );
check( 'a move into a temporary tank carries its own area: not in doubt', ! Public_Facts::relaid_since( '2026-11-12', array( array_merge( $move, array( 'to_area' => 'clean', 'from_area' => 'clean' ) ) ), array( 9 => '2026-11-26 19:00:00', 5 => '2026-11-26 19:00:00' ), $tz_utc ) );

/* ------------------------------------------------------------------ */
echo "R7. The owner's line: sold out, backorders, no record, every fish held, differing dates\n";

$opts     = array( 'on' => true, 'tz' => $tz, 'now' => $now );
$released = Public_Store::work( $store, 502, $settings, $today, $now, $shops[502] );
check_same( 'released', 'Fish page: real dates (received 10-30-26, ready to ship 11-27-26).', Public_Facts::admin_line( $released, $opts ) );
check_same( 'sold out: the usual box', 'Fish page: the usual box (Quarantine Complete, no dates), because it is sold out or cannot be bought right now.', Public_Facts::admin_line( $released, array_merge( $opts, array( 'sold_out' => true ) ) ) );
check_same( 'backorders on: the usual box', 'Fish page: the usual box (Quarantine Complete, no dates), because backorders are on, so the shop may sell fish that are not in the tanks yet.', Public_Facts::admin_line( $released, array_merge( $opts, array( 'backorders' => true ) ) ) );
check_same( 'no Clean Room record', 'Fish page: the usual box (Quarantine Complete, no dates), because Systems has no fish group for this fish.', Public_Facts::admin_line( Public_Store::work( $store, 999, $settings, $today, $now, $one( 3 ) ), $opts ) );
$held_in = array(
	'today'     => $today,
	'now'       => $now,
	'tz'        => $tz,
	'stays'     => array( array( 'id' => 1, 'status' => 'cleared', 'qty_live' => 2, 'checkin_date' => '2026-10-30', 'cleared_date' => '2026-11-13', 'sale_ready_date' => '2026-11-27' ) ),
	'counts'    => array( 1 => array( 'qty' => 2 ) ),
	'reserve'   => true,
	'clean_ids' => array( 1 ),
);
check_same( 'every fish held', 'Fish page: the usual box (Quarantine Complete, no dates), because every fish of it in the tanks is already sold or held.', Public_Facts::admin_line( Public_Facts::build( $held_in ), $opts ) );
$lots = array();
for ( $i = 1; $i <= 200; $i++ ) {
	$lots[] = array( 'id' => $i, 'status' => 'cleared', 'qty_live' => 1, 'checkin_date' => '2026-10-30', 'cleared_date' => '2026-11-13', 'sale_ready_date' => '2026-11-27' );
}
$many = Public_Facts::build( array_merge( $held_in, array( 'stays' => $lots, 'counts' => array(), 'clean_ids' => range( 1, 200 ) ) ) );
check_same( 'exactly 200 open groups (the most the store reads): no answer, and the line says why', array( null, 'Fish page: the usual box (Quarantine Complete, no dates), because it has 200 or more open groups, too many to check.' ), array( $many['facts'], Public_Facts::admin_line( $many, $opts ) ) );
check_same( 'the Coming Soon release before the sale date: the shop sells it early', 'Press Coming Soon on the Fish groups tab to move it. Until you do, the shop starts selling it when the countdown ends, before its ready-to-ship date.', Public_Facts::differ_words( array( 'moment' => '2026-12-05', 'sale' => '2026-12-08' ) ) );
check_same( '… after it: it stays Coming Soon past its sale date', 'Press Coming Soon on the Fish groups tab to move it. Until you do, it stays Coming Soon until then, after its ready-to-ship date.', Public_Facts::differ_words( array( 'moment' => '2026-12-08', 'sale' => '2026-12-05' ) ) );
$GLOBALS['fh_meta'][503][ Public_Facts::RELEASE_META ] = ( new DateTimeImmutable( '2026-12-05 09:00:00', $tz ) )->getTimestamp();
check_contains( 'the save message when the sale date moved later', 'Until you do, the shop starts selling it then, before its ready-to-ship date.', Public_Facts::moment_mismatch_note( array( 503 ), '2026-12-08', $now ) );
check_contains( '… when it moved earlier', 'Until you do, it stays Coming Soon until then, after its ready-to-ship date.', Public_Facts::moment_mismatch_note( array( 503 ), '2026-12-01', $now ) );
$views = file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/views/meta-box.php' ) . file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/views/settings.php' );
check( 'the product box names no function; the switch says to wait for the page-cache check', false === strpos( $views, 'fishotel_cleanroom_public_facts()' ) && false !== strpos( $views, 'Leave this off until the page-cache check is done.' ) );
check( 'the product box links to the Stays tab when Coming Soon must be pressed again', false !== strpos( $views, 'Open the Fish groups tab to press Coming Soon' ) );

fh_finish();
