<?php
/**
 * Start QT late (0.46.37) — the day chosen for a whole fish order is kept
 * for the bags put in later. Until 0.46.37 it lived only on the groups:
 * "Start QT today" for the only waiting group of an order dropped it, and
 * the bags put in afterwards started QT on the Received day with no word.
 * Now it is kept (Qt_Start::ORDER_DAYS_OPTION, order id → day, no table)
 * until the person changes it — the phone's answer, the tick beside Check
 * in received fish, the order's QT start card — and used while it is still
 * to come; the phone's read-back names it (order.qtStart).
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/qt-start-order-day-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Admin_Workbook;
use FisHotel\Misc\Sections\Clean_Room\Orders;
use FisHotel\Misc\Sections\Clean_Room\Qt_Start;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Unpack;
use FisHotel\Misc\Sections\Clean_Room\Unpack_Bag;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

update_option( Store::DB_VERSION_OPTION, Store::DB_VERSION );

$today    = Replay::date_in_zone( time(), wp_timezone() );
$settings = Settings::get();
$actor    = array( 'actor_id' => 5 );
$late     = Replay::add_days( $today, 1 );

function od_store( array $lines ) {
	global $today;
	$store = new Fake_Store( array( 21 => 'Blonde Test Tang', 22 => 'Yellow Test Tang', 23 => 'Test Goby' ) );
	$id    = $store->save_order( Orders::normalize_order( array( 'ref' => '2026-53', 'supplier' => 'Reef Supply Co', 'status' => 'ordered', 'received_date' => $today ) ) );
	$rows  = array();
	foreach ( $lines as $line ) {
		$rows[] = Orders::normalize_line( array( 'species' => $line[0], 'qty_ordered' => $line[1], 'qty_received' => $line[2] ?? null, 'unit_price' => 10, 'worth' => 45, 'per_box' => 6 ) );
	}
	$store->save_order_lines( $id, $rows );
	return array( $store, $id );
}

function od_line( $store, $order_id, $no ) {
	return $store->order( $order_id )['lines'][ $no - 1 ];
}

function od_bag( $store, $order_id, $no, array $fields ) {
	global $today, $settings, $actor;
	$line = od_line( $store, $order_id, $no );
	$own  = ! empty( $line['stay_id'] ) ? Unpack::net_arrived( $store->events( (int) $line['stay_id'] ) ) : 0;
	return Unpack_Bag::put( $store, $order_id, array_merge( array( 'key' => 'k' . substr( md5( uniqid( '', true ) ), 0, 10 ), 'line_id' => (int) $line['id'], 'qty' => 1, 'dead' => 0, 'seen' => Unpack::seen_token( $line, $own ) ), $fields ), $actor, $today, $settings );
}

/** The QT start of a line's own group ('' = its Received day). */
function od_qt( $store, $order_id, $no ) {
	global $today, $settings;
	$stay = $store->stay( (int) od_line( $store, $order_id, $no )['stay_id'], $today, $settings );
	return ! empty( $stay['qt_start_late'] ) ? (string) $stay['qt_start_date'] : '';
}

delete_option( 'fishotel_cleanroom_order_qt_start' );

echo "1. The phone: Start QT late, then Start QT today for the only waiting group\n";
list( $s, $o ) = od_store( array( array( 'Yellow Test Tang', 2 ), array( 'Blonde Test Tang', 1 ), array( 'Test Goby', 3 ) ) );
$a = od_bag( $s, $o, 1, array( 'qty' => 2, 'received' => $today, 'qt_start' => $late, 'parts' => array( array( 'tank' => 512, 'qty' => 2 ) ) ) );
check( 'the first bag starts QT late', empty( $a['error'] ) && $late === od_qt( $s, $o, 1 ), $a );
$t = Qt_Start::set( $s, array( (int) od_line( $s, $o, 1 )['stay_id'] ), $today, array( 'actor_id' => 5, 'source' => 'qr' ), $today, $settings );
check( '"Start QT today" for that group: it starts today (its Received day)', array() !== $t['set'] && '' === od_qt( $s, $o, 1 ), $t );
$screen = Unpack_Bag::screen( $s, $o, $today, $settings );
check( 'the phone still shows the order\'s QT start (order.qtStart)', $late === $screen['order']['qtStart'], $screen['order'] );
$b = od_bag( $s, $o, 2, array( 'qty' => 1, 'parts' => array( array( 'tank' => 511, 'qty' => 1 ) ) ) );
check( 'the next bag starts QT on the day chosen for the order, not on Received', empty( $b['error'] ) && $late === od_qt( $s, $o, 2 ), array( $b, od_qt( $s, $o, 2 ) ) );
check( '…and says so', false !== strpos( (string) $b['message'], 'QT starts' ), $b['message'] );
check( 'the order keeps the day', $late === Qt_Start::order_day( $o, $today ) );
$rb = array( 'size' => '', 'qty' => 3, 'dead' => 0, 'tanks' => array( array( 'tank' => 513, 'qty' => 3 ) ), 'qt' => $late );
$c  = od_bag( $s, $o, 3, array( 'qty' => 3, 'parts' => array( array( 'tank' => 513, 'qty' => 3 ) ), 'readback' => json_encode( $rb ) ) );
check( 'a read-back naming that day is what is stored', empty( $c['error'] ) && $late === od_qt( $s, $o, 3 ), $c );

echo "2. On the day itself it is still read; from the day after, a new bag starts on its Received day\n";
check( 'order_day() is read on the chosen day itself', $late === Qt_Start::order_day( $o, $late ) );
check( '…and no more from the day after it', '' === Qt_Start::order_day( $o, Replay::add_days( $late, 1 ) ) );
Qt_Start::keep_order_day( 999, Replay::add_days( $today, 3 ), $late );
$kept = get_option( Qt_Start::ORDER_DAYS_OPTION, array() );
check( 'a write on the chosen day keeps it', isset( $kept[ $o ] ) && isset( $kept[999] ), $kept );
Qt_Start::keep_order_day( 999, Replay::add_days( $today, 3 ), Replay::add_days( $late, 1 ) );
$kept = get_option( Qt_Start::ORDER_DAYS_OPTION, array() );
check( 'days that are over are dropped at the next write', ! isset( $kept[ $o ] ) && isset( $kept[999] ), $kept );
Qt_Start::keep_order_day( 998, $today, $today );
check( 'a day kept for today itself is kept', $today === Qt_Start::order_day( 998, $today ) );
Qt_Start::keep_order_day( 998, '', $today );
Qt_Start::keep_order_day( 999, '', Replay::add_days( $late, 1 ) );
check( '…and a day forgotten leaves no option behind', false === get_option( Qt_Start::ORDER_DAYS_OPTION, false ) );

echo "2a. The bag put in on the chosen day itself, after one group's Start QT today\n";
// Received today, Start QT late tomorrow; line 1's group starts QT today, so no two groups share
// tomorrow any more. Tomorrow, line 2's bag starts QT tomorrow, as the order chose (it started on
// the Received day: the kept day was read only while still to come).
list( $s, $o ) = od_store( array( array( 'Yellow Test Tang', 2 ), array( 'Test Goby', 2 ), array( 'Blonde Test Tang', 1 ) ) );
od_bag( $s, $o, 1, array( 'qty' => 2, 'received' => $today, 'qt_start' => $late, 'parts' => array( array( 'tank' => 512, 'qty' => 2 ) ) ) );
Qt_Start::set( $s, array( (int) od_line( $s, $o, 1 )['stay_id'] ), $today, array( 'actor_id' => 5, 'source' => 'qr' ), $today, $settings );
check( 'line 1\'s group now starts QT today', '' === od_qt( $s, $o, 1 ) );
$screen = Unpack_Bag::screen( $s, $o, $late, $settings );
check( 'on the chosen day the phone still shows it (order.qtStart)', $late === $screen['order']['qtStart'], $screen['order'] );
$line = od_line( $s, $o, 2 );
$b    = Unpack_Bag::put( $s, $o, array( 'key' => 'kday2abcdef', 'line_id' => (int) $line['id'], 'qty' => 2, 'dead' => 0, 'seen' => Unpack::seen_token( $line, 0 ), 'parts' => array( array( 'tank' => 513, 'qty' => 2 ) ) ), $actor, $late, $settings );
$stay = $s->stay( (int) od_line( $s, $o, 2 )['stay_id'], $late, $settings );
check( 'a bag put in on the chosen day starts QT on it, not on the Received day', empty( $b['error'] ) && ! empty( $stay['qt_start_late'] ) && $late === (string) $stay['qt_start_date'], array( $b, $stay['qt_start_date'] ?? null, $stay['qt_start_late'] ?? null ) );
delete_option( Qt_Start::ORDER_DAYS_OPTION );

echo "3. The person changes it\n";
list( $s, $o ) = od_store( array( array( 'Yellow Test Tang', 2 ), array( 'Blonde Test Tang', 1 ) ) );
od_bag( $s, $o, 1, array( 'qty' => 2, 'received' => $today, 'qt_start' => Replay::add_days( $today, 2 ), 'parts' => array( array( 'tank' => 512, 'qty' => 2 ) ) ) );
$card = Qt_Start::set_for_order( $s, $s->order( $o ), $late, array( 'actor_id' => 5 ), $today, $settings );
check( 'the order\'s QT start card: the order keeps the new day', '' === $card['error'] && $late === Qt_Start::order_day( $o, $today ), $card );
$card = Qt_Start::set_for_order( $s, $s->order( $o ), '', array( 'actor_id' => 5 ), $today, $settings );
check( '"Same as Received": the order forgets it, the next bag starts on Received', '' === $card['error'] && '' === Qt_Start::order_day( $o, $today ) );
od_bag( $s, $o, 2, array( 'qty' => 1, 'parts' => array( array( 'tank' => 511, 'qty' => 1 ) ) ) );
check( '…so it does', '' === od_qt( $s, $o, 2 ) );
list( $s, $o ) = od_store( array( array( 'Yellow Test Tang', 2 ), array( 'Blonde Test Tang', 1 ) ) );
od_bag( $s, $o, 1, array( 'qty' => 2, 'received' => $today, 'qt_start' => '', 'parts' => array( array( 'tank' => 512, 'qty' => 2 ) ) ) );
check( 'the phone\'s answer without Start QT late keeps nothing', '' === Qt_Start::order_day( $o, $today ) );

echo "4. The desk's tick beside Check in received fish\n";
list( $s, $o ) = od_store( array( array( 'Yellow Test Tang', 2, 2 ), array( 'Blonde Test Tang', 1 ) ) );
$r = Admin_Workbook::checkin_request( $s, $s->order( $o ), array( 'qt_start' => $late ), $today, $settings, 5 );
check( 'the desk\'s check-in with Start QT late: the order keeps the day', empty( $r['error'] ) && $late === Qt_Start::order_day( $o, $today ), $r );
$panel = Qt_Start::order_panel( $s, $s->order( $o ), array(), $today, $settings, Settings::protocols() );
check( 'with no group holding it, the desk\'s tick still comes pre-ticked with that day', $late === $panel['other'], $panel );
$b = od_bag( $s, $o, 2, array( 'qty' => 1, 'parts' => array( array( 'tank' => 511, 'qty' => 1 ) ) ) );
check( 'a bag put in on the phone afterwards starts QT on it', empty( $b['error'] ) && $late === od_qt( $s, $o, 2 ), $b );
delete_option( Qt_Start::ORDER_DAYS_OPTION );
// The tick comes pre-ticked with the kept day; left unticked, the check-in forgets it (0.46.37).
list( $s, $o ) = od_store( array( array( 'Yellow Test Tang', 2, 2 ), array( 'Test Goby', 1 ) ) );
Qt_Start::keep_order_day( $o, $late, $today );
$r = Admin_Workbook::checkin_request( $s, $s->order( $o ), array( 'qt_late_shown' => '1' ), $today, $settings, 5 );
check( 'Start QT late shown and left unticked: these fish start QT on Received, and the order forgets the kept day', empty( $r['error'] ) && '' === od_qt( $s, $o, 1 ) && '' === Qt_Start::order_day( $o, $today ), array( $r, Qt_Start::order_day( $o, $today ) ) );
$b = od_bag( $s, $o, 2, array( 'qty' => 1, 'parts' => array( array( 'tank' => 511, 'qty' => 1 ) ) ) );
check( '…a bag put in on the phone afterwards starts QT on Received too', empty( $b['error'] ) && '' === od_qt( $s, $o, 2 ), $b );
list( $s, $o ) = od_store( array( array( 'Yellow Test Tang', 2, 2 ), array( 'Test Goby', 1 ) ) );
Qt_Start::keep_order_day( $o, $late, $today );
Admin_Workbook::checkin_request( $s, $s->order( $o ), array(), $today, $settings, 5 );
check( 'a page from before (no qt_late_shown): the kept day stays, as before', $late === Qt_Start::order_day( $o, $today ) );
delete_option( Qt_Start::ORDER_DAYS_OPTION );

fh_finish();
