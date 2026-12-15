<?php
/**
 * Start QT late (0.46.36) — the pure rules: a "qt_start:YYYY-MM-DD" note
 * sets the day treatment began, "qt_start:" takes it back, the latest
 * note wins; a QT start before Received or after Finished QT is ignored
 * and flagged; the day number and the suggested Ready to ship day count
 * from it; a group whose day is below 1 is waiting; the write checks;
 * the Undo of a QT start note; the fence over notes typed before
 * 0.46.36; effective() from the cached row equals state().
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/qt-start-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Replay;

$chicago = new DateTimeZone( 'America/Chicago' );
$opts    = array(
	'sale_ready_days' => 28,
	'tz'              => $chicago,
	'tank_areas'      => array( 10 => 'spa', 20 => 'clean' ),
);

$fh_qid = 0;
function qev( $type, $at, $qty = null, $to = null, $from = null, $note = '' ) {
	global $fh_qid;
	$fh_qid++;
	return array(
		'id'           => $fh_qid,
		'type'         => $type,
		'qty'          => $qty,
		'from_tank_id' => $from,
		'to_tank_id'   => $to,
		'note'         => $note,
		'event_at'     => $at,
	);
}

/** The effective() of a state, the way the Store caches it. */
function qt_cached( array $state, $today, array $extra = array() ) {
	return Replay::effective(
		array_merge(
			array(
				'status'            => $state['stored_status'],
				'checkin_date'      => $state['checkin_date'],
				'cleared_date'      => $state['cleared_date'],
				'sale_ready_date'   => $state['sale_ready_override'],
				'qt_start_override' => $state['qt_start_override'],
			),
			$extra
		),
		$today,
		array( 'sale_ready_days' => 28 )
	);
}

echo "1. The rule (Replay::qt_start())\n";
check( 'no own day → the Received day', array( 'date' => '2026-12-11', 'ignored' => '' ) === Replay::qt_start( '2026-12-11', null ) );
check( 'no own day and Received unknown → unknown', array( 'date' => '', 'ignored' => '' ) === Replay::qt_start( '', null ) );
check( 'an own day after Received → the own day', array( 'date' => '2026-12-14', 'ignored' => '' ) === Replay::qt_start( '2026-12-11', '2026-12-14' ) );
check( 'an own day before Received → ignored, flagged', array( 'date' => '2026-12-11', 'ignored' => Replay::QT_IGNORED_BEFORE ) === Replay::qt_start( '2026-12-11', '2026-12-10' ) );
check( 'an own day after Finished QT → ignored, flagged', array( 'date' => '2026-12-11', 'ignored' => Replay::QT_IGNORED_AFTER ) === Replay::qt_start( '2026-12-11', '2026-12-20', '2026-12-19' ) );
check( 'an own day ON the Finished QT day is kept', '2026-12-19' === Replay::qt_start( '2026-12-11', '2026-12-19', '2026-12-19' )['date'] );
check( 'Received unknown + an own day → a QT day all the same', array( 'date' => '2026-12-14', 'ignored' => '' ) === Replay::qt_start( '', '2026-12-14' ) );
check( 'decision 2 lives in one constant: 14 days', 14 === Replay::QT_START_MAX_LATE );

echo "2. A group with a late QT start\n";
$e = array(
	qev( 'arrival', '2026-12-11 18:00:00', 6, 10 ),
	qev( 'note', '2026-12-11 18:05:00', null, null, null, 'qt_start:2026-12-14' ),
);
$s = Replay::state( array(), $e, '2026-12-12', $opts );
check( 'Received stays the arrival day', '2026-12-11' === $s['checkin_date'] );
check( 'QT start 12-14, late, own', '2026-12-14' === $s['qt_start_date'] && true === $s['qt_start_late'] && '2026-12-14' === $s['qt_start_override'] && '' === $s['qt_start_ignored'] );
check( 'on 12-12 the day is below 1 and the group is waiting', -1 === $s['day'] && true === $s['qt_waiting'] && 'in_qt' === $s['status'] );
$s = Replay::state( array(), $e, '2026-12-13', $opts );
check( 'on 12-13 day 0, still waiting', 0 === $s['day'] && $s['qt_waiting'] );
$s = Replay::state( array(), $e, '2026-12-14', $opts );
check( 'on the QT start day it is day 1, no longer waiting', 1 === $s['day'] && false === $s['qt_waiting'] );
check( 'the suggested Ready to ship day counts from the QT start (12-14 + 28)', '2027-01-11' === $s['sale_ready_suggested'] );
check( 'a chosen Ready to ship day is not moved by it', null === $s['sale_ready_date'] );

$e2 = array_merge( $e, array( qev( 'note', '2026-12-12 18:00:00', null, null, null, 'qt_start:' ) ) );
$s  = Replay::state( array(), $e2, '2026-12-14', $opts );
check( '"qt_start:" takes it back: day from Received again', null === $s['qt_start_override'] && '2026-12-11' === $s['qt_start_date'] && 4 === $s['day'] && false === $s['qt_start_late'] );

$e3 = array_merge( $e, array( qev( 'note', '2026-12-12 18:00:00', null, null, null, 'qt_start:2026-12-12' ) ) );
$s  = Replay::state( array(), $e3, '2026-12-14', $opts );
check( 'the latest note wins, even an earlier day', '2026-12-12' === $s['qt_start_date'] && 3 === $s['day'] );

$e4 = array( qev( 'arrival', '2026-12-11 18:00:00', 6, 10 ), qev( 'note', '2026-12-11 18:05:00', null, null, null, 'qt_start:2026-12-09' ) );
$s  = Replay::state( array(), $e4, '2026-12-14', $opts );
check( 'a QT start before Received: Received counts, flagged', '2026-12-11' === $s['qt_start_date'] && Replay::QT_IGNORED_BEFORE === $s['qt_start_ignored'] && 4 === $s['day'] && '2026-12-09' === $s['qt_start_override'] );

$e5 = array_merge( $e, array( qev( 'clear', '2026-12-13 18:00:00', null, null, null, 'cleared:2026-12-13' ) ) );
$s  = Replay::state( array(), $e5, '2026-12-14', $opts );
check( 'cleared before the planned QT start: the QT start is ignored, flagged; the group is not waiting', Replay::QT_IGNORED_AFTER === $s['qt_start_ignored'] && '2026-12-11' === $s['qt_start_date'] && false === $s['qt_waiting'] && 'cleared' === $s['status'] );

$e6 = array( qev( 'arrival', '2026-12-11 18:00:00', 2, 10, null, 'arrived:unknown' ), qev( 'note', '2026-12-12 18:00:00', null, null, null, 'qt_start:2026-12-12' ) );
$s  = Replay::state( array(), $e6, '2026-12-14', $opts );
check( 'Received unknown + a QT start: a day number, Received still unknown', '' === $s['checkin_date'] && $s['checkin_unknown'] && 3 === $s['day'] && false === $s['qt_start_late'] );

$e7 = array( qev( 'arrival', '2026-12-11 18:00:00', 6, 10 ), qev( 'note', '2026-12-11 18:05:00', null, null, null, 'qt_start:2026-12-14' ), qev( 'note', '2026-12-12 18:00:00', null, null, null, 'checkin:2026-12-15' ) );
$s  = Replay::state( array(), $e7, '2026-12-16', $opts );
check( 'Received corrected to after the QT start: the QT start is ignored and flagged', Replay::QT_IGNORED_BEFORE === $s['qt_start_ignored'] && '2026-12-15' === $s['qt_start_date'] && 2 === $s['day'] );

echo "3. effective() from the cached row is state()\n";
foreach ( array( $e, $e2, $e3, $e4, $e5, $e6, $e7 ) as $i => $events ) {
	foreach ( array( '2026-12-12', '2026-12-14', '2026-12-30' ) as $day ) {
		$st  = Replay::state( array(), $events, $day, $opts );
		$eff = qt_cached( $st, $day );
		$ok  = true;
		foreach ( array( 'day', 'status', 'qt_start_override', 'qt_start_date', 'qt_start_late', 'qt_waiting', 'qt_start_ignored', 'sale_ready_suggested', 'sale_ready' ) as $k ) {
			$ok = $ok && $st[ $k ] === $eff[ $k ];
		}
		check( 'set ' . ( $i + 1 ) . ' on ' . $day, $ok );
	}
}

echo "4. The write checks (Replay::qt_start_check())\n";
check( 'not a date → invalid', 'invalid' === Replay::qt_start_check( '12/14/26', null, '2026-12-11', '2026-12-15', 'in_qt' ) );
check( 'before Received → before', 'before' === Replay::qt_start_check( '2026-12-10', null, '2026-12-11', '2026-12-15', 'in_qt' ) );
check( 'Received + 14 is allowed, + 15 → late', 'ok' === Replay::qt_start_check( '2026-12-25', null, '2026-12-11', '2026-12-15', 'in_qt' ) && 'late' === Replay::qt_start_check( '2026-12-26', null, '2026-12-11', '2026-12-15', 'in_qt' ) );
check( 'more than 14 days after today → ahead', 'ahead' === Replay::qt_start_check( '2027-01-10', null, '', '2026-12-15', 'in_qt' ) );
check( 'a finished (cleared / closed) group → finished', 'finished' === Replay::qt_start_check( '2026-12-14', null, '2026-12-11', '2026-12-15', 'cleared' ) && 'finished' === Replay::qt_start_check( '2026-12-14', null, '2026-12-11', '2026-12-15', 'closed' ) );
check( 'what it already has → same', 'same' === Replay::qt_start_check( '2026-12-14', '2026-12-14', '2026-12-11', '2026-12-15', 'in_qt' ) );
check( 'the Received day with no own day → same (nothing to write)', 'same' === Replay::qt_start_check( '2026-12-11', null, '2026-12-11', '2026-12-15', 'in_qt' ) );
check( 'the Received day with an own day → ok, written as "qt_start:"', 'ok' === Replay::qt_start_check( '2026-12-11', '2026-12-14', '2026-12-11', '2026-12-15', 'in_qt' ) && '' === Replay::qt_start_value( '2026-12-11', '2026-12-11' ) );
check( 'empty with an own day → ok (back to Received)', 'ok' === Replay::qt_start_check( '', '2026-12-14', '2026-12-11', '2026-12-15', 'in_qt' ) );
check( 'a new day → ok', 'ok' === Replay::qt_start_check( '2026-12-14', null, '2026-12-11', '2026-12-15', 'in_qt' ) && '2026-12-14' === Replay::qt_start_value( '2026-12-14', '2026-12-11' ) );

echo "5. Undo\n";
$before = Replay::state( array(), array( $e[0] ), '2026-12-14', $opts );
$comp   = Replay::compensating( $e[1], $before );
check( 'the undo of a QT start writes back none ("qt_start:")', is_array( $comp ) && 'note' === $comp['type'] && 'qt_start:' === $comp['note'] );
$undone = array_merge( $e, array( array_merge( $comp, array( 'id' => 900, 'event_at' => '2026-12-14 20:00:00' ) ) ) );
$s      = Replay::state( array(), $undone, '2026-12-14', $opts );
check( 'after the undo the day counts from Received', 4 === $s['day'] && null === $s['qt_start_override'] );
$before2 = Replay::state( array(), $e, '2026-12-14', $opts );
$comp2   = Replay::compensating( $e3[2], $before2 );
check( 'the undo of a change writes back the day before', 'qt_start:2026-12-14' === $comp2['note'] );
$tagged = array_merge( $undone, array( array( 'id' => 901, 'type' => 'note', 'note' => 'undo of #' . $e[1]['id'], 'event_at' => '2026-12-14 20:01:00' ) ) );
check( 'never twice: is_undone() sees the "undo of #" note', Replay::is_undone( $tagged, $e[1]['id'] ) );

echo "6. The fence: notes typed before 0.46.36 are plain notes\n";
$typed = array( qev( 'arrival', '2026-12-01 18:00:00', 3, 10 ), qev( 'note', '2026-12-02 18:00:00', null, null, null, 'qt_start:2026-12-05' ) );
$s     = Replay::state( array(), $typed, '2026-12-06', array_merge( $opts, array( 'qt_start_fence' => $typed[1]['id'] ) ) );
check( 'a note at or below the fence changes nothing', null === $s['qt_start_override'] && 6 === $s['day'] );
$s = Replay::state( array(), $typed, '2026-12-06', $opts );
check( 'without a fence it is read', '2026-12-05' === $s['qt_start_override'] && 2 === $s['day'] );

echo "7. Waiting is only for a group still in QT\n";
check( 'qt_fields(): an own QT start still to come waits while in QT', true === Replay::qt_fields( '2026-12-11', '2026-12-20', null, 'in_qt', '2026-12-15' )['qt_waiting'] );
check( '…never once it finished QT (Finished day unknown) or is closed', false === Replay::qt_fields( '2026-12-11', '2026-12-20', null, 'cleared', '2026-12-15' )['qt_waiting'] && false === Replay::qt_fields( '2026-12-11', '2026-12-20', null, 'closed', '2026-12-15' )['qt_waiting'] );
$fin = array( qev( 'arrival', '2026-12-11 18:00:00', 3, 10 ), qev( 'note', '2026-12-11 19:00:00', null, null, null, 'qt_start:2026-12-20' ), qev( 'clear', '2026-12-14 18:00:00', null, null, null, 'cleared:unknown' ) );
$s   = Replay::state( array(), $fin, '2026-12-15', $opts );
check( 'a group finished by hand (day unknown) with a later own QT start: not waiting', 'cleared' === $s['status'] && empty( $s['qt_waiting'] ), json_encode( array( $s['status'], $s['qt_waiting'] ?? null ) ) );

fh_finish();
