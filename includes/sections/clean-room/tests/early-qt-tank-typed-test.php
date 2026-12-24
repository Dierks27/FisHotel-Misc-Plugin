<?php
/**
 * The QT runs before the count (0.46.42): a tank in the other building is
 * typed on a line — every way it can get stored, as one table.
 *
 * Which Save stored it x whether the QT has started x where the line stood x
 * the other line of the order. The order's QT runs in Building 600; Tank 511
 * is in Building 500. After the press that stored it, one plain Save as the
 * drawn page posts it. The rules, for every row:
 *
 *   before the QT starts  the QT follows the tank: the page, To do on the
 *                         QT start day and the check-in all say Building 500;
 *   once it has started   a tank never moves it by itself: the Save says
 *                         where the fish are read and what to do, the
 *                         check-in is refused, and with Building 500 ticked
 *                         and saved it goes through;
 *   did not come          a tank typed on such a line says and moves nothing.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/early-qt-tank-typed-test.php
 * Fish, orders and people are invented.
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/missed-helpers.php';
require_once __DIR__ . '/early-qt-helpers.php';

use FisHotel\Misc\Sections\Clean_Room\Early_Qt;

$received = '2026-12-02';
$qt       = '2026-12-04';

/** One row: what breaks a rule. */
function tt_row( $stored, $started, $stood, $rest ) {
	global $received, $qt;
	$bad = array();
	$is  = static function ( $true, $what ) use ( &$bad ) {
		if ( ! $true ) {
			$bad[] = is_string( $what ) ? $what : json_encode( $what, JSON_UNESCAPED_UNICODE );
		}
	};
	$s     = od_room( $received );
	$lines = array( array( 'Test Goby', 5, 'a tank there' === $stood ? 611 : 0 ) );
	if ( 'none' !== $rest ) {
		$lines[] = array( 'Test Tang', 4, 'waits in a tank there' === $rest ? 621 : 0 );
	}
	$o   = eq_order( $s, '2027-A1', $lines, $received, 6 );
	$ids = od_ids( $s, $o );
	eq_save( $s, $o, $received, array( 'qt' => $qt ) );
	$today = od_day( $s, $started ? '2026-12-05' : '2026-12-03' );
	if ( 'is in' === $rest ) {
		eq_checkin( $s, $o, $today, array( $ids[1] => array( 4 ) ) );
	} elseif ( 'did not come' === $rest ) {
		eq_save( $s, $o, $today, array( 'lines' => array( $ids[1] => array( 'qty_received' => '0' ) ) ) );
	}
	$tank = array( 'tank_id' => (string) tank_id( $s, 511 ) );
	$zero = false;
	$gen  = Early_Qt::of( $s, $o )['gen'];
	switch ( $stored ) {
		case 'Check in, refused':
			$told = eq_checkin( $s, $o, $today, array( $ids[0] => array( 5, 0, 511 ) ) );
			$is( empty( $told['created'] ) && 0 === strpos( (string) ( $told['error'] ?? '' ), 'Nothing was checked in.' ), array( 'the check-in is refused', $told ) );
			break;
		case 'a Save with a day that is refused':
			$told = eq_save( $s, $o, $today, array( 'qt' => '2026-12-28', 'lines' => array( $ids[0] => $tank ) ) );
			$is( false !== strpos( (string) $told['message'], 'The QT start of these fish was not changed' ), $told['message'] );
			break;
		case 'a Save':
			eq_save( $s, $o, $today, array( 'lines' => array( $ids[0] => $tank ) ) );
			break;
		case 'a Save that says did not come':
			eq_save( $s, $o, $today, array( 'lines' => array( $ids[0] => $tank + array( 'qty_received' => '0' ) ) ) );
			$zero = true;
			break;
		case 'a Save that says did not come, corrected':
			eq_save( $s, $o, $today, array( 'lines' => array( $ids[0] => $tank + array( 'qty_received' => '0' ) ) ) );
			eq_save( $s, $o, $today, array( 'lines' => array( $ids[0] => array( 'qty_received' => '5' ) ) ) );
			break;
		case 'the Save that corrects did not come':
			eq_save( $s, $o, $today, array( 'lines' => array( $ids[0] => array( 'qty_received' => '0' ) ) ) );
			eq_save( $s, $o, $today, array( 'lines' => array( $ids[0] => $tank + array( 'qty_received' => '5' ) ) ) );
			$row = eq_page( $s, $o, $today )['row'];
			$is( $started || false !== strpos( $row, 'Building 500' ), "at once the row says: $row" );
			break;
	}
	$is( tank_id( $s, 511 ) === (int) $s->order( $o )['lines'][0]['tank_id'], 'the tank is not stored' );
	$said = (string) eq_save( $s, $o, $today )['message'];
	$row  = eq_page( $s, $o, $today )['row'];
	$tang = in_array( $rest, array( 'waits', 'waits in a tank there' ), true );
	if ( $zero ) {
		$is( 'Fish order saved.' === $said, "did not come, and the Save says: $said" );
		$is( $tang ? $gen === Early_Qt::of( $s, $o )['gen'] : array() === Early_Qt::index(), 'did not come, and the record moved' );
		if ( $tang ) {
			$told = eq_save( $s, $o, $today, array( 'qt' => $started ? '2026-12-03' : '2026-12-05' ) );
			$last = od_notes( $s );
			$is( false === strpos( (string) $told['message'], 'Building 500' ) && false !== strpos( (string) $told['message'], 'in Building 600' ), 'another day, and it is in: ' . $told['message'] );
			$is( ! array_filter( $last, static function ( $note ) { return false !== strpos( $note, 'Building 500' ) || preg_match( '/12-0[35]-26.*Test Goby/', $note ); } ), $last );
		}
		return $bad;
	}
	if ( ! $started ) {
		$is( false !== strpos( $row, 'Building 500' ) && ( $tang || false === strpos( $row, 'Building 600' ) ), "the row says: $row" );
		od_day( $s, $qt );
		$grey = eq_grey( $s, $qt );
		$is( false !== strpos( $grey['b5'][0] ?? '', 'Test Goby' ) && false === strpos( json_encode( $grey['b6'] ?? '' ), 'Test Goby' ), array( 'To do', $grey ) );
		$told = eq_checkin( $s, $o, $qt, array( $ids[0] => array( 5 ) ) );
		$is( 1 === (int) ( $told['created'] ?? 0 ) && 511 === od_where( $s, $o, $qt )['Test Goby'], array( 'the check-in', $told ) );
		return $bad;
	}
	$is( false !== strpos( $said, 'Test Goby (Tank 511) is in Building 500, but its QT has run in Building 600 since 12-04-26. If they stood there all along, tick that building and Save.' ), "the Save says: $said" );
	$is( $gen === Early_Qt::of( $s, $o )['gen'], 'and nothing is written' );
	$is( array( 'b6' ) === array_keys( eq_grey( $s, $today ) ), array( 'To do', eq_grey( $s, $today ) ) );
	$told = eq_checkin( $s, $o, $today, array( $ids[0] => array( 5 ) ) );
	$is( empty( $told['created'] ) && false !== strpos( (string) ( $told['error'] ?? '' ), 'Choose a tank in Building 600' ), array( 'the check-in', $told ) );
	eq_save( $s, $o, $today, array( 'where' => array( 5, 6 ) ) );
	$grey = eq_grey( $s, $today )['b5'][0] ?? '';
	$is( '' !== $grey && ( 'waits' === $rest ? false === strpos( $grey, 'Test ' ) : false !== strpos( $grey, 'Test Goby' ) ), array( 'ticked: To do', eq_grey( $s, $today ) ) ); // (With a line on auto in one of two buildings the order is named, not its fish.)
	$told = eq_checkin( $s, $o, $today, array( $ids[0] => array( 5 ) ) );
	$is( 1 === (int) ( $told['created'] ?? 0 ) && 511 === od_where( $s, $o, $today )['Test Goby'], array( 'ticked: the check-in', $told ) );
	return $bad;
}

echo "A tank in the other building, typed before the count\n";
$rows = 0;
foreach ( array( 'Check in, refused', 'a Save with a day that is refused', 'a Save', 'a Save that says did not come', 'a Save that says did not come, corrected', 'the Save that corrects did not come' ) as $stored ) {
	foreach ( array( 'before the QT starts' => false, 'once it has started' => true ) as $when => $started ) {
		$wrong = array();
		foreach ( array( 'auto', 'a tank there' ) as $stood ) {
			foreach ( array( 'none', 'waits', 'waits in a tank there', 'is in', 'did not come' ) as $rest ) {
				$rows++;
				foreach ( tt_row( $stored, $started, $stood, $rest ) as $what ) {
					$wrong[] = "it stood in $stood, the other line: $rest — $what";
				}
			}
		}
		check( "stored by $stored, $when", ! $wrong, implode( "\n       ", array_slice( $wrong, 0, 8 ) ) );
	}
}
check_same( 'every row was walked', 120, $rows );

fh_finish();
