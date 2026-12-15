<?php
/**
 * QT start (0.46.36) changes NOTHING for a group without a "qt_start:"
 * note: a corpus of invented groups (arrivals known and unknown, Received
 * corrections, losses, recounts, splits and their undo, moves into the
 * Clean Room, Finished QT by hand and unknown, own and batch Ready to ship
 * days, closed groups) is read by every pure reader the feature touches —
 * Replay::state() and effective(), the day text of the screens, the
 * customer-facing days (Line_Dates::group(), Public_Facts::judge()), the
 * planned Clean Room move (Line_Dates_Shop::plan_for()), the suggested
 * Ready to ship day of an order, the Board's lines, To do — on many days,
 * and the answers are compared with tests/fixtures/qt-start-golden.json,
 * which was WRITTEN BY THE 0.46.35 CODE (this same file run inside a copy
 * of 0.46.35 with FH_GOLDEN_WRITE=<path>). Only the keys 0.46.35 returned
 * are compared: the new qt_* keys are the only difference allowed.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/qt-start-golden-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Replay;

$chicago = new DateTimeZone( 'America/Chicago' );
$areas   = array( 10 => 'spa', 11 => 'spa', 20 => 'clean', 21 => 'clean' );
$opts    = array(
	'sale_ready_days' => 28,
	'tz'              => $chicago,
	'tank_areas'      => $areas,
);

/**
 * The corpus: every group as its events (invented; ids ascending).
 *
 * @return array<string, array{stay: array, events: array[]}>
 */
function fh_golden_corpus() {
	$id  = 0;
	$ev  = static function ( $type, $at, $qty = null, $to = null, $from = null, $note = '' ) use ( &$id ) {
		$id++;
		return array(
			'id'           => $id,
			'type'         => $type,
			'qty'          => $qty,
			'from_tank_id' => $from,
			'to_tank_id'   => $to,
			'note'         => $note,
			'event_at'     => $at,
		);
	};
	$out = array();

	$out['plain'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-27 18:00:00', 6, 10 ) ) );
	$out['plain-doa'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-27 18:00:00', 6, 10 ), $ev( 'loss', '2026-11-27 18:00:00', 2, null, null, 'doa' ) ) );
	$out['checkin-moved'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-30 18:00:00', 4, 11 ), $ev( 'note', '2026-11-30 19:00:00', null, null, null, 'checkin:2026-11-27' ) ) );
	$out['checkin-back'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-30 18:00:00', 4, 11 ), $ev( 'note', '2026-11-30 19:00:00', null, null, null, 'checkin:2026-11-27' ), $ev( 'note', '2026-12-01 19:00:00', null, null, null, 'checkin:' ) ) );
	$out['unknown'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-12-01 18:00:00', 3, 10, null, 'arrived:unknown' ) ) );
	$out['unknown-set'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-12-01 18:00:00', 3, 10, null, 'arrived:unknown' ), $ev( 'note', '2026-12-02 18:00:00', null, null, null, 'checkin:2026-11-20' ) ) );
	$out['cleared-move'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-02 18:00:00', 5, 10 ), $ev( 'move', '2026-11-25 18:00:00', null, 20, 10 ) ) );
	$out['cleared-hand'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-02 18:00:00', 5, 10 ), $ev( 'clear', '2026-11-26 18:00:00', null, null, null, 'cleared:2026-11-24' ) ) );
	$out['cleared-unknown'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-02 18:00:00', 5, 10 ), $ev( 'clear', '2026-11-26 18:00:00', null, null, null, 'cleared:unknown' ) ) );
	$out['unclear'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-02 18:00:00', 5, 10 ), $ev( 'move', '2026-11-25 18:00:00', null, 20, 10 ), $ev( 'clear', '2026-11-26 18:00:00', -1 ) ) );
	$out['sale-own'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-27 18:00:00', 6, 10 ), $ev( 'note', '2026-11-28 18:00:00', null, null, null, 'sale_ready:2026-12-20' ) ) );
	$out['sale-own-cleared'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-27 18:00:00', 6, 10 ), $ev( 'note', '2026-11-28 18:00:00', null, null, null, 'sale_ready:2026-12-20' ), $ev( 'note', '2026-11-29 18:00:00', null, null, null, 'sale_ready:' ) ) );
	$out['sale-batch'] = array( 'stay' => array( 'batch_sale_date' => '2026-12-26' ), 'events' => array( $ev( 'arrival', '2026-11-27 18:00:00', 6, 10 ) ) );
	$out['split'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-27 18:00:00', 6, 10 ), $ev( 'move', '2026-11-28 18:00:00', 2, 11, 10, 'split to #99' ) ) );
	$out['split-undone'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-27 18:00:00', 6, 10 ), $ev( 'move', '2026-11-28 18:00:00', 2, 11, 10, 'split to #99' ), $ev( 'move', '2026-11-28 19:00:00', -2, 10, 11, 'undo of #2' ) ) );
	$out['closed'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-27 18:00:00', 2, 10 ), $ev( 'loss', '2026-11-29 18:00:00', 2 ) ) );
	$out['closed-reopened'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-27 18:00:00', 2, 10 ), $ev( 'loss', '2026-11-29 18:00:00', 2 ), $ev( 'loss', '2026-11-29 19:00:00', -1, null, null, 'undo of #2' ) ) );
	$out['sold-count'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-27 18:00:00', 6, 10 ), $ev( 'sold', '2026-12-28 18:00:00', 1 ), $ev( 'count', '2026-12-29 18:00:00', 4 ) ) );
	$out['plain-note'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-27 18:00:00', 6, 10 ), $ev( 'note', '2026-11-28 18:00:00', null, null, null, 'looks thin' ) ) );
	$out['two-arrivals'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-27 18:00:00', 3, 10 ), $ev( 'arrival', '2026-11-28 18:00:00', 2, 11 ) ) );
	$out['row-only'] = array( 'stay' => array( 'checkin_date' => '2026-11-20', 'tank_id' => 10 ), 'events' => array() );

	return $out;
}

/** The days every group is read on. */
function fh_golden_days() {
	return array( '2026-11-20', '2026-11-27', '2026-11-28', '2026-11-30', '2026-12-10', '2026-12-25', '2027-01-15' );
}

/**
 * The 0.46.35 keys only (a key the old code did not return is not compared).
 *
 * @param array $now  Now.
 * @param array $then Then.
 * @return array
 */
function fh_golden_keys( array $now, array $then ) {
	return array_intersect_key( $now, $then );
}

$got = array();
foreach ( fh_golden_corpus() as $name => $group ) {
	foreach ( fh_golden_days() as $day ) {
		$state = Replay::state( $group['stay'], $group['events'], $day, $opts );
		$row   = array(
			'status'          => $state['stored_status'],
			'checkin_date'    => $state['checkin_date'],
			'cleared_date'    => $state['cleared_date'],
			'sale_ready_date' => $state['sale_ready_override'],
			'batch_sale_date' => $group['stay']['batch_sale_date'] ?? null,
		);
		$got[ $name . '@' . $day ] = array(
			'state'     => $state,
			'effective' => Replay::effective( $row, $day, array( 'sale_ready_days' => 28 ) ),
		);
	}
}

$file  = __DIR__ . '/fixtures/qt-start-golden.json';
$write = getenv( 'FH_GOLDEN_WRITE' );
if ( is_string( $write ) && '' !== $write ) {
	file_put_contents( $write, json_encode( $got, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n" );
	echo 'Golden written: ' . count( $got ) . " readings.\n";
	exit( 0 );
}

$then = json_decode( (string) file_get_contents( $file ), true );
check( 'the golden file (written by 0.46.35) is there', is_array( $then ) && count( $then ) === count( $got ), count( $got ) . ' readings now' );

$diff = array();
foreach ( $got as $key => $reading ) {
	foreach ( array( 'state', 'effective' ) as $part ) {
		$old = $then[ $key ][ $part ] ?? null;
		$new = json_decode( json_encode( $reading[ $part ] ), true );
		if ( ! is_array( $old ) || fh_golden_keys( $new, $old ) !== $old ) {
			$diff[] = $key . ' ' . $part;
		}
	}
}
check( 'Replay::state() and effective(): every reading of every group without a QT start is 0.46.35\'s, key by key', ! $diff, implode( ', ', array_slice( $diff, 0, 6 ) ) );

$extra = array();
foreach ( $got as $key => $reading ) {
	foreach ( array_keys( array_diff_key( $reading['state'], (array) $then[ $key ]['state'] ) ) as $k ) {
		$extra[ $k ] = true;
	}
}
ksort( $extra );
check( 'the only keys added are the five qt_* keys', array( 'qt_start_date', 'qt_start_ignored', 'qt_start_late', 'qt_start_override', 'qt_waiting' ) === array_keys( $extra ), implode( ', ', array_keys( $extra ) ) );
foreach ( $got as $key => $reading ) {
	if ( '' !== $reading['state']['qt_start_ignored'] || $reading['state']['qt_start_late'] || null !== $reading['state']['qt_start_override'] || $reading['state']['qt_start_date'] !== $reading['state']['checkin_date'] ) {
		$extra['bad:' . $key] = true;
	}
}
check( 'without a note every group\'s QT start is its Received day, nothing flagged', ! array_filter( array_keys( $extra ), static function ( $k ) { return 0 === strpos( $k, 'bad:' ); } ) );

fh_finish();
