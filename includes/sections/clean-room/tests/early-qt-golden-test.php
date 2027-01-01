<?php
/**
 * The QT runs before the count (0.46.42): NOTHING OF IT USED = 0.46.41.
 *
 * Random fish rooms live thirty days each (schedule-rule-helpers.php:
 * groups, late QT starts, a temporary tank, schedules changed, doses given,
 * forgotten and typed late, answers), with fish orders in every state that
 * starts no QT before the count: typed and not received; received and not
 * counted; with a "Start QT late" day kept by an earlier version
 * (0.46.38 to 0.46.41) and a Spa building; saved on the order page without
 * the tick; checked in at the desk with and without a QT start; checked in
 * on the phone, bag by bag. Every day, everything a person reads — the
 * room, the Board and the app's Board, To do, the red box, the Dose sheet,
 * three phone screens, the shelf's look ahead, the order page of an order
 * whose fish are all in — is one fingerprint, and so are what is stored
 * (groups, events, tank log, orders, lines, options) and how often the
 * store's counted readers ran. fixtures/early-qt-golden.json holds the
 * fingerprints this file wrote when it ran on the 0.46.41 code
 * (FH_EQ_GOLDEN_WRITE=1; written again on that code for 0.46.43): it uses
 * nothing 0.46.41 does not have. What 0.46.44 adds beside the lines of the
 * phone's list is taken out before (rr_as_before_0_46_44()); the file was
 * not written again for it. Nor for 0.46.45: the key each building of the
 * app's Board carries since then (where a late building's line on the app's
 * Today opens it) is taken out before (gd_no_keys()).
 *
 * FH_EQ_ROOMS=<n> FH_EQ_GOLDEN=<file> compares more rooms with a file
 * written by the older code.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/early-qt-golden-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/missed-helpers.php';
require_once __DIR__ . '/schedule-rule-helpers.php';
require_once FISHOTEL_MISC_PATH . 'includes/sections/clean-room/class-app-board.php';

use FisHotel\Misc\Sections\Clean_Room\Admin_Workbook;
use FisHotel\Misc\Sections\Clean_Room\App_Board;
use FisHotel\Misc\Sections\Clean_Room\Orders;
use FisHotel\Misc\Sections\Clean_Room\Qt_Start;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Unpack_Bag;

$GLOBALS['fh_orders_seen'] = array();

/** The app's Board without its buildings' keys ("b6", 0.46.45). */
function gd_no_keys( array $app ) {
	foreach ( $app['areas'] as $a => $area ) {
		foreach ( $area['systems'] as $s => $system ) {
			unset( $app['areas'][ $a ]['systems'][ $s ]['key'] );
		}
	}
	return $app;
}

/** A fish order: lines [ species, ordered, received or null, tank ]. */
function gd_order( $s, $ref, array $head, array $lines ) {
	$id  = $s->save_order( Orders::normalize_order( array( 'ref' => $ref, 'supplier' => 'Reef Supply Co', 'status' => 'ordered' ) + $head ) );
	$out = array();
	foreach ( $lines as $line ) {
		$out[] = Orders::normalize_line( array( 'species' => $line[0], 'qty_ordered' => $line[1], 'unit_price' => 10, 'worth' => 40, 'per_box' => 6 ) + ( null !== $line[2] ? array( 'qty_received' => $line[2] ) : array() ) + ( $line[3] ? array( 'tank_id' => tank_id( $s, $line[3] ) ) : array() ) );
	}
	$s->save_order_lines( $id, $out );
	return $id;
}

/** The order page's Save, the control unticked. */
function gd_save( $s, $id, $today ) {
	$order = $s->order( $id );
	return Admin_Workbook::save_order( $s, array_intersect_key( $order, array_flip( array( 'ref', 'supplier', 'status', 'received_date', 'building_id', 'cost_mode', 'lines' ) ) ) + array( 'qt_late_save' => '1', 'qt_late_tick' => '0', 'qt_late_day' => '', 'qt_late_drawn' => '' ), $id, $today );
}

/**
 * Without how long ago a reading was by the machine's clock ("3 h ago"),
 * and without "overdue" of a copper flag: since 0.46.43 a test that is due
 * today is not overdue by the age of the last reading (copper-due-test.php).
 */
function gd_timeless( $json ) {
	return (string) preg_replace( array( '/"(ago|copper_ago|relative)":"[^"]*"/', '/"overdue":(true|false)/' ), array( '"$1":""', '"overdue":null' ), $json );
}

/** What the check-in wrote "now" (the machine's clock) put on the tests' clock. */
function gd_now( $s, $from, $today ) {
	global $settings;
	foreach ( $s->events as $id => $event ) {
		if ( $id > $from && gmdate( 'Y-m-d' ) === substr( (string) $event['event_at'], 0, 10 ) ) {
			$s->events[ $id ]['event_at'] = (string) $s->clock;
			$s->replay( (int) $event['stay_id'], $today, $settings );
		}
	}
}

/** The fingerprints of one room: one per day. */
function gd_room( $seed ) {
	global $settings, $protocols;
	$plain = $protocols;
	$GLOBALS['fh_options'] = $GLOBALS['gd_options'];
	$at    = static function ( $n ) {
		return Replay::add_days( '2026-12-01', (int) $n );
	};
	$days  = array();
	$on    = array(
		1 => static function ( $s, $today ) {
			gd_order( $s, '2027-T1', array(), array( array( 'Test Goby', 4, null, 0 ) ) );
			gd_order( $s, '2027-T2', array( 'received_date' => $today, 'building_id' => 5 ), array( array( 'Test Blenny', 4, null, 0 ), array( 'Test Wrasse', 2, null, 611 ) ) );
			// Kept by a Save of 0.46.38 to 0.46.41: it starts nothing by itself.
			Qt_Start::keep_pending( gd_order( $s, '2027-T3', array( 'received_date' => $today, 'building_id' => 6 ), array( array( 'Test Dart', 3, null, 0 ) ) ), Replay::add_days( $today, 2 ) );
		},
		3 => static function ( $s, $today ) {
			gd_save( $s, $s->order_by_ref( '2027-T2' )['id'], $today );
		},
		4 => static function ( $s, $today ) use ( $seed ) {
			global $settings;
			$id   = gd_order( $s, '2027-T4', array( 'received_date' => Replay::add_days( $today, $seed % 2 ? 0 : -2 ), 'building_id' => 6 ), array( array( 'Test Tang', 3, 3, 0 ), array( 'Test Angel', 2, 2, 512 ) ) );
			$from = $s->events ? max( array_keys( $s->events ) ) : 0;
			Admin_Workbook::checkin_request( $s, $s->order( $id ), array( 'different' => array_column( $s->order( $id )['lines'], 'id' ) ) + ( $seed % 3 ? array() : array( 'qt_start' => Replay::add_days( $today, 1 ) ) ), $today, $settings, 8 );
			gd_now( $s, $from, $today );
		},
		6 => static function ( $s, $today ) {
			global $settings;
			$id   = gd_order( $s, '2027-T5', array( 'received_date' => $today ), array( array( 'Test Moor', 3, null, 0 ), array( 'Test Chub', 2, null, 0 ) ) );
			$from = $s->events ? max( array_keys( $s->events ) ) : 0;
			$line = $s->order( $id )['lines'][0];
			Unpack_Bag::put( $s, $id, array( 'line_id' => $line['id'], 'qty' => 3, 'dead' => 0, 'parts' => array( array( 'tank' => 513, 'qty' => 3 ) ), 'key' => 'bag0000001', 'different' => 1 ), array( 'actor_id' => 8, 'source' => 'qr' ), $today, $settings );
			gd_now( $s, $from, $today );
		},
	);
	$see = static function ( $today, $text, $s ) use ( &$days ) {
		global $settings, $protocols;
		$reads = $s->reads;
		$app   = App_Board::build( array( 'tanks' => $s->room( $today, $settings, $protocols )['tanks'], 'buildings' => $s->buildings(), 'todo' => $s->room( $today, $settings, $protocols )['todo'], 'settings' => $settings, 'protocols' => $protocols, 'today' => $today ) );
		$app   = gd_no_keys( $app );
		$reads = array_diff_key( $s->reads, $reads ) + $reads;
		ksort( $reads );
		$kept = $GLOBALS['fh_options'];
		ksort( $kept );
		$days[ $today ] = substr( md5( gd_timeless( $text ) ), 0, 8 ) . substr( md5( gd_timeless( json_encode( $app ) ) ), 0, 8 ) . substr( md5( serialize( array( $s->stays, $s->events, $s->logs, $s->orders, $s->lines ) ) ), 0, 8 ) . substr( md5( serialize( $kept ) ), 0, 8 ) . substr( md5( serialize( $reads ) ), 0, 8 );
	};
	rr_live( $seed, $see, array( 'days' => 26, 'on' => $on, 'need' => 6 ) );
	$protocols = $plain;
	return $days;
}

$GLOBALS['gd_options'] = $GLOBALS['fh_options'];
$rooms                 = max( 1, (int) ( getenv( 'FH_EQ_ROOMS' ) ?: 12 ) );
$file                  = getenv( 'FH_EQ_GOLDEN' ) ?: __DIR__ . '/fixtures/early-qt-golden.json';
$now                   = array();
for ( $seed = 1; $seed <= $rooms; $seed++ ) {
	$now[ 'room ' . $seed ] = gd_room( 4200 + $seed );
}
if ( getenv( 'FH_EQ_GOLDEN_WRITE' ) ) {
	file_put_contents( $file, json_encode( $now, JSON_PRETTY_PRINT ) . "\n" );
	echo "written: $file\n";
	exit( 0 );
}
echo "Nothing of it used: every screen, every stored value and every read as on 0.46.41\n";
$old  = (array) json_decode( (string) file_get_contents( $file ), true );
$what = array( 'the screens', 'the app\'s Board', 'what is stored', 'the options', 'the reads' );
$bad  = array();
foreach ( $now as $room => $days ) {
	foreach ( $days as $day => $print ) {
		$was = (string) ( $old[ $room ][ $day ] ?? '' );
		foreach ( $was === $print ? array() : $what as $at => $name ) {
			if ( substr( $was, 8 * $at, 8 ) !== substr( $print, 8 * $at, 8 ) ) {
				$bad[] = "$room, $day: $name";
			}
		}
	}
}
check( count( $now ) . ' rooms, ' . array_sum( array_map( 'count', $now ) ) . ' days, the same as the 0.46.41 code gave', ! $bad && count( $old ) >= count( $now ), count( $bad ) . ' differ: ' . implode( ' · ', array_slice( $bad, 0, 8 ) ) );
check( 'no option of it is there', ! array_key_exists( 'fishotel_cleanroom_early_qt', $GLOBALS['fh_options'] ) );
fh_finish();
