<?php
/**
 * Start QT late (0.46.36) on the phone (Front Desk): the Arrival sheet
 * with Start QT late (the arrival, then the note; one Undo for both;
 * refused days write nothing), the act "qtstart" (the ticked groups, at
 * most 20, one Undo for all; a finished group refused by name), the Undo
 * of a QT start, and what a group tells the page (qtStart, qtOwn,
 * qtWaiting) — a group without one tells exactly what it told before.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/qt-start-phone-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

update_option( Store::DB_VERSION_OPTION, Store::DB_VERSION );

$today    = Replay::date_in_zone( time(), wp_timezone() ); // The acts stamp events with the real clock.
$settings = Settings::get();
$store    = new Fake_Store( array( 21 => 'Blonde Test Tang' ) );

function qctx( Fake_Store $store, $tank_number, $actor = 8 ) {
	global $settings, $today;
	return array(
		'store'    => $store,
		'settings' => $settings,
		'today'    => $today,
		'tank'     => $store->tank_by_number( $tank_number ),
		'base'     => array(
			'actor_id' => $actor,
			'source'   => 'qr',
		),
	);
}
function qact( Fake_Store $store, $tank_number, $act, array $raw, $actor = 8 ) {
	return Front_Desk::perform( $act, qctx( $store, $tank_number, $actor ), $raw );
}

$received = Replay::add_days( $today, -3 );
$start    = $today;

echo "1. Arrival with Start QT late\n";
$r = qact( $store, 511, 'arrival', array( 'product_id' => 21, 'qty' => 2, 'date' => $received, 'qt_start' => $start ) );
check( 'the arrival and the note: the toast names the QT start; one Undo for both (the note first)', empty( $r['error'] ) && false !== strpos( $r['message'], '2 × Blonde Test Tang in Tank 511 · QT started ' ) && 2 === count( $r['event_ids'] ) && $r['event_ids'][0] > $r['event_ids'][1], json_encode( $r ) );
$stay = $store->stay( 1, $today, $settings );
check( 'Received 3 days ago; QT start today; day 1', $received === $stay['checkin_date'] && $start === $stay['qt_start_date'] && 1 === $stay['day'] );
$occ = Front_Desk::occupant( $stay );
check( 'the page reads qtStart, qtOwn, not waiting', $start === $occ['qtStart'] && $start === $occ['qtOwn'] && false === $occ['qtWaiting'] );
$n = $store->event_count();
$r = qact( $store, 511, 'arrival', array( 'product_id' => 21, 'qty' => 1, 'date' => $received, 'qt_start' => Replay::add_days( $received, -1 ) ) );
check( 'a QT start before the arrival: refused, nothing written', isset( $r['error'] ) && false !== strpos( $r['error'], 'before the fish were received' ) && $store->event_count() === $n && 1 === count( $store->stays ) );
$r = qact( $store, 511, 'arrival', array( 'product_id' => 21, 'qty' => 1, 'date' => $received, 'qt_start' => Replay::add_days( $received, 15 ) ) );
check( 'more than 14 days after: refused, nothing written', isset( $r['error'] ) && $store->event_count() === $n );
$r = qact( $store, 512, 'arrival', array( 'product_id' => 21, 'qty' => 1 ) );
check( 'an arrival without it: exactly as before (one event, the old toast)', empty( $r['error'] ) && 1 === count( $r['event_ids'] ) && '1 × Blonde Test Tang in Tank 512' === $r['message'] );
$plain = Front_Desk::occupant( $store->stay( 2, $today, $settings ) );
check( 'a group without a QT start tells the page nothing new: qtStart "", qtOwn "", not waiting', '' === $plain['qtStart'] && '' === $plain['qtOwn'] && false === $plain['qtWaiting'] );

echo "2. The undo of an arrival with its QT start\n";
$u = qact( $store, 511, 'undo', array( 'event_ids' => $r_ids = array( $store->events( 1 )[1]['id'], $store->events( 1 )[0]['id'] ) ) );
check( 'one Undo takes both back: the group closes', empty( $u['error'] ) && 'closed' === $store->stay( 1, $today, $settings )['status'], json_encode( $u ) );

echo "3. Start QT on the phone (act qtstart)\n";
$a = qact( $store, 513, 'arrival', array( 'product_id' => 21, 'qty' => 3, 'date' => $received, 'qt_start' => Replay::add_days( $today, 2 ) ) );
$id3 = (int) $store->stays[ count( $store->stays ) ]['id'];
$s3  = $store->stay( $id3, $today, $settings );
check( 'a planned QT start: waiting today', true === $s3['qt_waiting'] && true === Front_Desk::occupant( $s3 )['qtWaiting'] );
$q = qact( $store, 513, 'qtstart', array( 'stay_ids' => (string) $id3, 'date' => $today ) );
check( '"Start QT today": one note, the answer names the group', empty( $q['error'] ) && 1 === count( $q['event_ids'] ) && 0 === strpos( $q['message'], 'Blonde Test Tang: QT started ' ), json_encode( $q ) );
check( '… day 1 now', 1 === $store->stay( $id3, $today, $settings )['day'] );
$q2 = qact( $store, 513, 'undo', array( 'event_ids' => $q['event_ids'] ) );
check( 'its Undo: waiting again', empty( $q2['error'] ) && true === $store->stay( $id3, $today, $settings )['qt_waiting'] );
$n3 = $store->event_count();
$q3 = qact( $store, 513, 'undo', array( 'event_ids' => $q['event_ids'] ) );
check( 'a second Undo changes nothing: still waiting, the same QT start (as for every note a phone Undo takes back, it writes the same value again)', true === $store->stay( $id3, $today, $settings )['qt_waiting'] && Replay::add_days( $today, 2 ) === $store->stay( $id3, $today, $settings )['qt_start_date'] );
$ids = array();
for ( $i = 0; $i < 21; $i++ ) {
	$ids[] = $i + 100;
}
$big = qact( $store, 513, 'qtstart', array( 'stay_ids' => implode( ',', $ids ), 'date' => $today ) );
check( 'more than 20 groups: refused with where to do it', isset( $big['error'] ) && 'That is 21 groups — set it on the fish order\'s QT start card.' === $big['error'] );
$store->record_event( 2, array( 'type' => 'clear', 'note' => 'cleared:' . $today, 'actor_id' => 8, 'source' => 'qr' ), $today, $settings );
$fin = qact( $store, 512, 'qtstart', array( 'stay_ids' => '2', 'date' => $today ) );
check( 'a finished group alone: refused by name', isset( $fin['error'] ) && false !== strpos( $fin['error'], 'finished QT' ), json_encode( $fin ) );
check( 'nothing ticked: refused', isset( qact( $store, 513, 'qtstart', array( 'stay_ids' => '' ) )['error'] ) );
check( 'not a date: refused', isset( qact( $store, 513, 'qtstart', array( 'stay_ids' => (string) $id3, 'date' => 'Monday' ) )['error'] ) );
$back = qact( $store, 513, 'qtstart', array( 'stay_ids' => (string) $id3, 'date' => '' ) );
check( 'an empty day: back to the Received day', empty( $back['error'] ) && null === $store->stay( $id3, $today, $settings )['qt_start_override'] && 4 === $store->stay( $id3, $today, $settings )['day'], json_encode( $back ) );
$events = $store->events( $id3 );
check( 'every phone write is source qr', 'qr' === end( $events )['source'] );

echo "4. Fish put into water already being dosed (decision 3: said once, nothing refused)\n";
$dosed = new Fake_Store( array( 21 => 'Blonde Test Tang' ) );
qact( $dosed, 511, 'arrival', array( 'product_id' => 21, 'qty' => 3, 'date' => Replay::add_days( $today, -8 ) ) );
$r = qact( $dosed, 512, 'arrival', array( 'product_id' => 21, 'qty' => 2, 'date' => $today, 'qt_start' => Replay::add_days( $today, 2 ) ) );
check( 'the toast says the water is on day 9 for 1 other group; the fish went in all the same', empty( $r['error'] ) && false !== strpos( $r['message'], 'QT starts ' ) && false !== strpos( $r['message'], 'Spa 500 is on day 9' ) && false !== strpos( $r['message'], 'for 1 other group. These fish are in that water from today' ) && 2 === count( $r['event_ids'] ), json_encode( $r ) );
$r = qact( $dosed, 513, 'arrival', array( 'product_id' => 21, 'qty' => 1, 'date' => $today ) );
check( '… an arrival without Start QT late reads exactly as before', empty( $r['error'] ) && '1 × Blonde Test Tang in Tank 513' === $r['message'], json_encode( $r ) );
$quiet = new Fake_Store( array( 21 => 'Blonde Test Tang' ) );
$r     = qact( $quiet, 512, 'arrival', array( 'product_id' => 21, 'qty' => 2, 'date' => $today, 'qt_start' => Replay::add_days( $today, 2 ) ) );
check( '… and a building nobody is dosed in says nothing more', empty( $r['error'] ) && false === strpos( $r['message'], 'Spa 500 is on' ), json_encode( $r ) );

fh_finish();
