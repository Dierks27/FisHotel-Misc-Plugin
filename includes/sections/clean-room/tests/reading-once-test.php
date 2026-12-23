<?php
/**
 * One copper reading is written once (0.46.40). Until 0.46.39.1 a dose on
 * the WHOLE system compared "Now" with the reading of the page's own tank
 * only: the reading typed on tank 512 was written a second time, on the
 * building, by "Log this dose" on the desk (it goes through the building's
 * first tank) and by the Dose sheet opened on another tank — History
 * showed the test twice. Now it compares with the reading of the water
 * that is dosed. Nothing else of a dose changes.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/reading-once-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Admin_Temp;
use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

$GLOBALS['fh_user_caps'][ Clean_Room::CAPABILITY ] = array( 8 );
$GLOBALS['fh_current_user']                       = 8;

$settings = Settings::get();
$today    = Replay::date_in_zone( time(), wp_timezone() );
$base     = array( 'actor_id' => 8, 'source' => 'qr' );

/** Building 500 with a group on day 2 (the copper dose to 2.4 is due), and the reading typed on one of its tanks. */
function room_with( $read_on, $value = '2.16' ) {
	global $settings, $today, $base;
	$s  = new Fake_Store();
	$t  = $s->tank_by_number( 511 );
	$id = $s->create_stay( array( 'species' => 'Test Goby', 'checkin_date' => Replay::add_days( $today, -1 ), 'tank_id' => (int) $t['id'] ) );
	$s->record_event( $id, array( 'type' => 'arrival', 'qty' => 2, 'to_tank_id' => (int) $t['id'], 'event_at' => gmdate( 'Y-m-d H:i:s', time() - 86400 ) ), $today, $settings );
	// Copper went in on its QT start day: the quarantine runs, and day 2's dose is due.
	$s->log_dose( (int) $t['building_id'], 0, 'copper', 30, 'ml', '', 8, 'qr', Store::site_noon_utc( Replay::add_days( $today, -1 ) ) );
	if ( $read_on > 0 ) {
		Front_Desk::perform( 'copper', array( 'store' => $s, 'settings' => $settings, 'today' => $today, 'tank' => $s->tank_by_number( $read_on ), 'base' => $base ), array( 'value' => $value ) );
	}
	return $s;
}

/** kind|tank|building|value of every reading. */
function readings( Fake_Store $s ) {
	$out = array();
	foreach ( $s->logs as $row ) {
		if ( 'copper' === $row['kind'] ) {
			$out[] = (int) $row['tank_id'] . '|' . (int) $row['building_id'] . '|' . $row['value'];
		}
	}
	return $out;
}

/** The doses of today (the one of the day before is room_with()'s). */
function doses( Fake_Store $s ) {
	$n = -1;
	foreach ( $s->logs as $row ) {
		$n += 'dose' === $row['kind'] ? 1 : 0;
	}
	return $n;
}

$sheet = array( 'medication' => 'copper', 'amount' => '34', 'unit' => 'ml', 'whole' => 1, 'calc' => 1, 'now' => '2.16', 'target' => '2.4', 'seen' => '' );

echo "1. The desk: Log this dose after a reading typed on another tank\n";
$s   = room_with( 512 );
$b   = (int) $s->tank_by_number( 512 )['building_id'];
$t2  = (int) $s->tank_by_number( 512 )['id'];
$tab = Admin_Temp::desk_doses( $s, Front_Desk::todo_screen( $s->room( $today, $settings, Settings::protocols() )['todo'], $settings ), $today, $settings );
$raw = null;
foreach ( $tab['blocks'] as $block ) {
	foreach ( $block['items'] as $item ) {
		if ( (int) $block['building_id'] === $b && 'add' === ( $item['level']['state'] ?? '' ) ) {
			$raw = array( 'nonce' => wp_create_nonce( Admin::NONCE_AJAX ), 'act' => 'todo_dose', 'scope' => 'system', 'building' => (string) $b, 'tank' => '0', 'label' => $item['label'], 'seen' => $item['level']['seen'] ) + Admin_Temp::shown_fields( $item['level'] );
		}
	}
}
check( 'the line offers the dose from the reading on tank 512', null !== $raw && '2.16' === $raw['shown_now'], json_encode( $raw ) );
$res = Admin_Temp::request( $s, (array) $raw, $today, $settings );
check( '…logged, and it says the reading was there already', true === $res['ok'] && false !== strpos( $res['message'], 'copper reading 2.16 was logged already' ), json_encode( $res ) );
check_same( '…the one reading stays the one on tank 512', array( $t2 . '|0|2.16' ), readings( $s ) );
check_same( '…and one dose', 1, doses( $s ) );
$room = $s->room( $today, $settings, Settings::protocols() );
foreach ( $room['tanks'] as $tank ) {
	if ( 511 !== (int) $tank['number'] ) {
		continue;
	}
	$done = array();
	foreach ( $tank['todo'] as $item ) {
		$done[ $item['label'] ] = $item['done'];
	}
	check( '…tank 511 shows that reading, its copper test and its copper dose done', 2.16 === $tank['copper']['value'] && true === $done['Copper test'] && true === $done['Copper Power to 2.4'], json_encode( $done ) );
}

echo "2. The phone: the Dose sheet of another tank, the whole system\n";
$ctx = static function ( Fake_Store $s, $number ) use ( $settings, $today, $base ) {
	return array( 'store' => $s, 'settings' => $settings, 'today' => $today, 'tank' => $s->tank_by_number( $number ), 'base' => $base );
};
$s = room_with( 512 );
$r = Front_Desk::perform( 'dose', $ctx( $s, 511 ), $sheet );
check( 'dosed; one reading in the log', empty( $r['error'] ) && 'already' === $r['reading'] && 1 === count( readings( $s ) ) && 1 === doses( $s ), json_encode( array( $r, readings( $s ) ) ) );

$s = room_with( 512, '2.45' );
$r = Front_Desk::perform( 'dose', $ctx( $s, 511 ), array_merge( $sheet, array( 'amount' => '', 'now' => '2.45' ) ) );
check( 'at the target, nothing to add: the reading is not written again either', empty( $r['error'] ) && 'already' === $r['reading'] && 1 === count( readings( $s ) ), json_encode( $r ) );

$s = room_with( 512 );
Front_Desk::perform( 'copper', $ctx( $s, 511 ), array( 'value' => '2.2' ) );
$r = Front_Desk::perform( 'dose', $ctx( $s, 512 ), $sheet );
check( 'the page\'s own tank has it, a later one stands on another tank: still not written again', 'already' === ( $r['reading'] ?? '' ) && 2 === count( readings( $s ) ), json_encode( readings( $s ) ) );
foreach ( array( array( 511, 512 ), array( 512, 511 ) ) as $pair ) {
	$s = room_with( $pair[0] );
	Front_Desk::perform( 'copper', $ctx( $s, $pair[1] ), array( 'value' => '2.2' ) );
	foreach ( array_keys( $s->logs ) as $n => $id ) { // A minute between the rows: the other tank's reading is the later one.
		$s->logs[ $id ]['logged_at'] = 'copper' === $s->logs[ $id ]['kind'] ? gmdate( 'Y-m-d H:i:s', strtotime( Store::site_noon_utc( $today ) . ' UTC' ) + 60 * $n ) : $s->logs[ $id ]['logged_at'];
	}
	$seen = \FisHotel\Misc\Sections\Clean_Room\Dose::waters( $s, $s->tank_by_number( $pair[0] ), $today, $settings );
	$r    = Front_Desk::perform( 'dose', $ctx( $s, $pair[0] ), $sheet );
	check( "tank {$pair[0]} has 2.16, tank {$pair[1]} a later 2.2, a dose from tank {$pair[0]}'s page with its own 2.16: not written again", 2.2 === $seen['system']['reading']['value'] && 2.16 === $seen['tank']['reading']['value'] && 'already' === ( $r['reading'] ?? '' ) && 2 === count( readings( $s ) ), json_encode( array( $r, readings( $s ) ) ) );
}

echo "3. As before\n";
$s = room_with( 512 );
$r = Front_Desk::perform( 'dose', $ctx( $s, 511 ), array_merge( $sheet, array( 'now' => '2.1' ) ) );
check( 'another number typed as Now is a new reading: written, on the building', 'logged' === ( $r['reading'] ?? '' ) && array( $t2 . '|0|2.16', '0|' . $b . '|2.1' ) === readings( $s ), json_encode( readings( $s ) ) );
$s = room_with( 0 );
$r = Front_Desk::perform( 'dose', $ctx( $s, 511 ), $sheet );
check( 'no reading today: written, on the building', 'logged' === ( $r['reading'] ?? '' ) && array( '0|' . $b . '|2.16' ) === readings( $s ) );
$s = room_with( 512 );
$r = Front_Desk::perform( 'dose', $ctx( $s, 511 ), array_merge( $sheet, array( 'whole' => 0 ) ) );
check( 'this tank alone: another tank\'s reading is not this tank\'s, written on it', 'logged' === ( $r['reading'] ?? '' ) && 2 === count( readings( $s ) ) );

fh_finish();
