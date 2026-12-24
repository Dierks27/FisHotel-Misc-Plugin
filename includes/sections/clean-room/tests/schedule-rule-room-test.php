<?php
/**
 * A step's day by a rule (0.46.41) in the whole room: To do on the desk
 * and the phone, the Board, the red box, the Dose sheet, the bath day and
 * what the shelf still needs.
 *
 * - The owner's rule against a model of its own: the first dose on the
 *   first Wednesday after each group's own QT start, the second 6 days
 *   after the REAL first dose (given on its day, 1, 2, 3 days late, not at
 *   all), by the run rule in force; no day by day it is asked again.
 * - A schedule changed from "day 8 / day 14" to the rule while a group
 *   whose QT started on a Wednesday is in quarantine: every screen the
 *   same, day by day, before, on and after the change, in random rooms.
 * - Another QT start: what a changed schedule always does (README) — also
 *   to the bath, and on the very day of the change. (Saved between the
 *   two doses, and two batches a week apart: schedule-rule-change-test.php.)
 *
 * FH_RULE_ROOMS=300 lives more rooms (CI: 10).
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/schedule-rule-room-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/missed-helpers.php';
require_once __DIR__ . '/schedule-rule-helpers.php';

use FisHotel\Misc\Sections\Clean_Room\Dose;
use FisHotel\Misc\Sections\Clean_Room\Line_Dates_Shop;
use FisHotel\Misc\Sections\Clean_Room\Medications;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Past_Due;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Shelf_Need;

$one   = $fname . ' 1';
$two   = $fname . ' 2';
$plain = Settings::protocols();
$ruled = $plain;
$ruled['templates']['14 Day CM'] = rr_owner_steps();

/** The next given weekday after a date, by PHP's own calendar. */
function model_next( $date, $day = 'wednesday' ) {
	return ( new DateTimeImmutable( $date, new DateTimeZone( 'UTC' ) ) )->modify( 'next ' . $day )->format( 'Y-m-d' );
}

echo "1. Every QT start day, both Spa buildings: asked on the Wednesday and the Tuesday, on no other day\n";
$protocols = Settings::save_protocols( $ruled );
$bad       = array();
$weekend   = array();
for ( $i = 0; $i < 7; $i++ ) {
	foreach ( array( 5 => 511, 6 => 611 ) as $bid => $tank ) {
		$start = Replay::add_days( '2026-12-21', $i ); // Over the year end.
		$s     = fresh();
		$id    = group( $s, $tank, 'Test Goby', 2, $start );
		$wed   = model_next( $start );
		$want  = array( $wed => $one, Replay::add_days( $wed, 6 ) => $two );
		$seen  = array();
		for ( $n = 0; $n < 22; $n++ ) {
			$today    = Replay::add_days( $start, $n );
			$s->clock = $today . ' 15:00:00';
			others_done( $s, $bid, $start, $today, $today );
			$asked = asked_on( $s, $bid, $today );
			$sheet = array_column( Dose::waters( $s, $s->tank_by_number( $tank ), $today, $settings, $protocols )['system']['items'], 'label' );
			foreach ( $asked as $label ) {
				$seen[ $today ] = $label;
				if ( ! in_array( $label, $sheet, true ) ) {
					$bad[] = "$start $today: not on the Dose sheet";
				}
				if ( gmdate( 'N', strtotime( $today . ' UTC' ) ) > 5 ) {
					$weekend[] = $today;
				}
				fluke( $s, $bid, $today );
			}
			if ( m( $s, $today )['items'] ) {
				$bad[] = "$start $today: a red line " . implode( ' ', texts( m( $s, $today ) ) );
			}
		}
		if ( $want !== $seen ) {
			$bad[] = "$start in $bid: " . json_encode( $seen );
		}
		$m = m( $s, Replay::add_days( $start, 14 ) );
		if ( 0 !== (int) ( $m['shift'][ $id ] ?? -1 ) || Replay::add_days( $wed, 6 ) !== walk( $m, 'b' . $bid, $fk, $id )['last'] || 'done' !== walk( $m, 'b' . $bid, $fk, $id )['state'] ) {
			$bad[] = "$start in $bid: the run or the bath day";
		}
	}
}
check( 'seven start days, two buildings, twenty-two days each', array() === $bad, implode( ' | ', array_slice( $bad, 0, 4 ) ) );
check( 'never on a weekend', array() === $weekend, implode( ' ', $weekend ) );

echo "2. The second dose follows the real first dose, by the rule in force (6 days, 7 still fine)\n";
$bad = array();
for ( $i = 0; $i < 7; $i++ ) {
	foreach ( array( 0, 1, 2, 3, 6, 9 ) as $late ) {
		$start = Replay::add_days( '2026-12-07', $i );
		$wed   = model_next( $start );
		$gave  = Replay::add_days( $wed, $late );
		$s     = fresh();
		$id    = group( $s, 511, 'Test Goby', 2, $start );
		$seen  = array();
		for ( $n = 0; $n < 30; $n++ ) {
			$today    = Replay::add_days( $start, $n );
			$s->clock = $today . ' 15:00:00';
			others_done( $s, 5, $start, $today, $today );
			$asked = asked_on( $s, 5, $today );
			if ( $asked ) {
				$seen[] = $today;
			}
			if ( $today === $gave || $today === Replay::add_days( $gave, 6 ) ) {
				fluke( $s, 5, $today );
			}
		}
		// Asked from its Wednesday until it is given, then 6 days after THAT day, and never again.
		$want = array();
		for ( $n = 0; $n <= $late; $n++ ) {
			$want[] = Replay::add_days( $wed, $n );
		}
		$want[] = Replay::add_days( $gave, 6 );
		if ( $want !== $seen ) {
			$bad[] = "$start late $late: " . implode( ' ', $seen );
		}
		$m = m( $s, Replay::add_days( $gave, 7 ) );
		if ( $late !== (int) $m['shift'][ $id ] ) {
			$bad[] = "$start late $late: the bath moved by " . $m['shift'][ $id ];
		}
	}
}
check( 'the first dose 0, 1, 2, 3, 6 and 9 days late: the second is asked 6 days after the day it was given; the bath moves with it, as today', array() === $bad, implode( ' | ', array_slice( $bad, 0, 4 ) ) );
$s  = fresh();
$id = group( $s, 511, 'Test Goby', 2, '2026-12-07' ); // Monday: Wed 12-09, Tue 12-15.
others_done( $s, 5, '2026-12-07', '2026-12-07', '2026-12-28' );
fluke( $s, 5, '2026-12-09' );
check( 'the second not given: asked on 12-15 and 12-16 (day 7 still holds, no red line)', array( $two ) === asked_on( $s, 5, '2026-12-15' ) && array( $two ) === asked_on( $s, 5, '2026-12-16' ) && array() === m( $s, '2026-12-16' )['items'] );
$m = m( $s, '2026-12-17' );
check( '…from 12-17 the run is broken: one red line, and the next dose is a new first dose', 1 === count( $m['items'] ) && 'broken' === walk( $m, 'b5', $fk, $id )['state'] && array( $one ) === asked_on( $s, 5, '2026-12-17' ), json_encode( texts( $m ) ) . json_encode( asked_on( $s, 5, '2026-12-17' ) ) );
fluke( $s, 5, '2026-12-18' );
check( '…given on 12-18: another 6 days after it, 12-24', array() === asked_on( $s, 5, '2026-12-19' ) && array( $two ) === asked_on( $s, 5, '2026-12-24' ) );
$s  = fresh();
$id = group( $s, 511, 'Test Goby', 2, '2026-12-07' );
others_done( $s, 5, '2026-12-07', '2026-12-07', '2026-12-28' );
$m = m( $s, '2026-12-10' );
check( 'the first not given: a red line the day after its Wednesday, naming that day', 1 === count( $m['items'] ) && '2026-12-09' === $m['items'][0]['due'] && false !== strpos( texts( $m )[0], '12-09-26' ), json_encode( texts( $m ) ) );
$r = answer( $s, '2026-12-10', $m['items'][0], 'log', array( 'amount' => '2', 'unit' => 'g' ) );
$r = isset( $r['message'] ) ? $r : answer( $s, '2026-12-10', $m['items'][0], verbs( $m['items'][0], '2026-12-10' )[0], array( 'amount' => '2', 'unit' => 'g' ) );
check( '…"It was done on 12-09-26": the second is on its Tuesday', isset( $r['message'] ) && array( $two ) === asked_on( $s, 5, '2026-12-15' ) && array() === asked_on( $s, 5, '2026-12-14' ), json_encode( $r ) );

echo "3. Two batches, two QT starts\n";
$s   = fresh();
$a   = group( $s, 511, 'Test Goby', 2, '2026-12-07' );   // Monday.
$b   = group( $s, 512, 'Test Blenny', 2, '2026-12-10' ); // Thursday, beside it in one water.
$c   = group( $s, 611, 'Test Wrasse', 2, '2026-12-10' ); // Thursday, in the other building.
$own = array();
for ( $n = 0; $n < 24; $n++ ) {
	$today    = Replay::add_days( '2026-12-07', $n );
	$s->clock = $today . ' 15:00:00';
	others_done( $s, 5, '2026-12-07', $today, $today );
	if ( $n >= 3 ) {
		others_done( $s, 6, '2026-12-10', $today, $today );
	}
	foreach ( $s->room( $today, $settings, $protocols )['tanks'] as $tank ) {
		foreach ( $tank['todo'] as $item ) {
			if ( 0 === strpos( $item['label'], $fname ) && empty( $item['done'] ) ) {
				$own[ (int) $item['stay_id'] ][] = substr( $today, 5 ) . ' day ' . $item['day'];
			}
		}
	}
	if ( in_array( $today, array( '2026-12-09', '2026-12-15' ), true ) ) {
		fluke( $s, 5, $today );
	}
}
check( 'the Monday batch: 12-09 (day 3) and 12-15 (day 9)', array( '12-09 day 3', '12-15 day 9' ) === $own[ $a ], json_encode( $own[ $a ] ) );
check( 'the Thursday batch in the same water: its own 12-16 (day 7) and 12-22 (day 13)', array( '12-16 day 7', '12-22 day 13' ) === $own[ $b ], json_encode( $own[ $b ] ) );
check( 'the Thursday batch in the other building: 12-16 first', '12-16 day 7' === $own[ $c ][0], json_encode( $own[ $c ] ) );
$s = fresh();
$a = group( $s, 511, 'Test Goby', 2, '2026-12-07' );
$c = group( $s, 512, 'Test Wrasse', 2, '2026-12-07' );
$s->record_event( $c, array( 'type' => 'note', 'note' => Replay::NOTE_QT_START . '2026-12-20', 'event_at' => FisHotel\Misc\Sections\Clean_Room\Store::site_noon_utc( '2026-12-07' ) ), '2026-12-07', $settings );
$waits = array();
for ( $n = 0; $n < 13; $n++ ) {
	others_done( $s, 5, '2026-12-07', Replay::add_days( '2026-12-07', $n ), Replay::add_days( '2026-12-07', $n ) );
	foreach ( $s->room( Replay::add_days( '2026-12-07', $n ), $settings, $protocols )['tanks'] as $tank ) {
		foreach ( $tank['todo'] as $item ) {
			$waits[ (int) $item['stay_id'] ][ $item['label'] ] = true;
		}
	}
}
check( 'fish whose QT has not started have no day at all', ! isset( $waits[ $c ] ) && isset( $waits[ $a ][ $one ] ), json_encode( array_keys( $waits ) ) );

echo "4. The bath day, and what the shelf still needs\n";
$s     = fresh();
$id    = group( $s, 511, 'Test Goby', 2, '2026-12-07' );
$ctx   = Past_Due::context( $protocols, $s->tanks(), $s->buildings() );
$stay  = $s->stay( $id, '2026-12-08', $settings );
check( 'the bath and move day is the schedule\'s day 16, for every QT start', '2026-12-22' === Line_Dates_Shop::plan_for( $ctx, $stay, (int) $stay['tank_id'] ) );
$meds  = Medications::from_settings( $settings );
$bad   = array();
for ( $i = 0; $i < 7; $i++ ) {
	$start = Replay::add_days( '2026-12-07', $i );
	$s     = fresh();
	group( $s, 511, 'Test Goby', 2, $start );
	$s->clock = $start . ' 15:00:00';
	$s->room( $start, $settings, $protocols );
	$look = Shelf_Need::look( $s->room_seen(), $start, $settings, $protocols, true, array( $fk ), $meds );
	$days = array();
	foreach ( $look['days'] as $date => $waters ) {
		if ( isset( $waters['b5'][ $fk ] ) ) {
			$days[] = $date;
		}
	}
	if ( array( model_next( $start ), Replay::add_days( model_next( $start ), 6 ) ) !== $days || 14 !== $look['copper_tests'] || null === $look['meds'][ $fk ] ) {
		$bad[] = "$start: " . implode( ' ', $days ) . ' ' . $look['copper_tests'];
	}
}
check( 'the need on the QT start day: two doses, on the Wednesday and the Tuesday of each start', array() === $bad, implode( ' | ', $bad ) );

echo "5. \"Day 8 / day 14\" changed to the rule, QT start on a Wednesday: nothing at all changes\n";
/** The QT start Wednesday 12-02: every screen on every day, with the schedule re-saved (or changed to the rule) on day $on. */
$tale = static function ( $on, $change, $first_dose ) use ( $plain, $ruled ) {
	global $protocols;
	$protocols = Settings::save_protocols( $plain );
	$s         = fresh();
	$texts     = array();
	group( $s, 511, 'Test Goby', 2, d( 2 ) );
	for ( $n = 2; $n < 24; $n++ ) {
		$today    = d( $n );
		$s->clock = $today . ' 15:00:00';
		$before   = $n - 1 === $on ? rr_day( $s, $today, true, false ) : '';
		if ( $n - 1 === $on ) {
			rr_save( $s, $change ? $ruled : $plain, $today );
			$texts[] = $before; // The same before the save…
		}
		$texts[] = rr_day( $s, $today, 0 === $n % 4 || $n - 1 === $on, false ); // …and after it.
		others_done( $s, 5, d( 2 ), $today, $today );
		if ( null !== $first_dose && ( $n - 1 === $first_dose || $n - 1 === $first_dose + 6 ) ) {
			fluke( $s, 5, $today );
		}
		$texts[] = rr_day( $s, $today, false, false );
	}
	return array( $texts, get_option( Missed::OPTION ) );
};
$bad  = array();
$log  = array();
foreach ( array( 3, 8, 9, 14, 16 ) as $on ) {
	foreach ( array( 8, 9, null ) as $dose ) {
		list( $a ) = $tale( $on, false, $dose );
		list( $b, $kept ) = $tale( $on, true, $dose );
		if ( $a !== $b ) {
			$bad[] = "changed on day $on, first dose on day " . json_encode( $dose ) . ': ' . count( array_diff_assoc( $a, $b ) ) . ' readings differ';
		}
		$log[ count( $kept['plans']['b5']['log'] ) ] = true;
	}
}
check( 'changed on day 3, 8, 9, 14 or 16, the first dose due today, given, given a day late, or never given: every screen the same, before and after', array() === $bad, implode( ' | ', $bad ) );
check( '…and the change is in the plan log (it is not that nothing happened)', array( 2 ) === array_keys( $log ) );
check( 'two readings on the change day itself: the same', ( static function () use ( $tale ) {
	list( $t ) = $tale( 8, true, 8 );
	return $t[ 2 * 7 ] === $t[ 2 * 7 + 1 ];
} )() );

echo "6. Random rooms, every QT start on one weekday: the rule against day numbers, from the first day or put in on the way\n";
$rooms = max( 1, (int) ( getenv( 'FH_RULE_ROOMS' ) ? getenv( 'FH_RULE_ROOMS' ) : 10 ) );
$live  = static function ( $seed, $first, array $from, array $to, $on ) {
	global $protocols;
	$protocols = Settings::save_protocols( $from );
	$texts     = array();
	$over      = false;
	rr_live(
		$seed,
		static function ( $day, $text, $s ) use ( &$texts, &$over, $first ) {
			foreach ( $s->stays as $stay ) {
				$start = (string) ( $stay['qt_start_date'] ?? '' );
				$over  = $over || ( '' !== $start && 1 !== Replay::day_number( $first, $start ) % 7 );
			}
			if ( ! $over ) { // An answer ("QT starts today") moved a QT start to another weekday: from there the day numbers are not the rule's any more.
				$texts[ $day ] = $text;
			}
		},
		array(
			'first'  => $first,
			'days'   => 26,
			'starts' => array( 0, 7, 14 ),
			'temp'   => false,
			'need'   => 6,
			'sheet'  => false,
			'on'     => array(
				$on => static function ( $s, $today ) use ( $to ) {
					rr_save( $s, $to, $today );
				},
			),
		)
	);
	return $texts;
};
$bad  = array();
$seen = 0;
$red  = 0;
for ( $r = 0; $r < $rooms; $r++ ) {
	$on    = ( 5 * $r + 7 ) % 24;
	$first = Replay::add_days( '2026-12-02', $r % 7 ); // Each weekday in turn, a Wednesday first (and then the seed itself).
	$as    = $plain;
	$day   = (int) Replay::day_number( $first, model_next( $first ) );
	foreach ( $as['templates']['14 Day CM'] as $at => $step ) {
		if ( in_array( $step['label'], array( $one, $two ), true ) ) {
			$as['templates']['14 Day CM'][ $at ]['day'] = $one === $step['label'] ? $day : $day + 6;
		}
	}
	if ( 0 === $r % 7 && $as !== $plain ) {
		$bad[] = 'a Wednesday is not the seed';
	}
	$a = $live( 4100 + $r, $first, $as, $as, $on );
	foreach ( 0 === $r % 4 ? array( $as, $ruled ) : array( $as ) as $from ) {
		foreach ( array_diff_assoc( $a, $live( 4100 + $r, $first, $from, $ruled, $on ) ) as $date => $text ) {
			$bad[] = ( $from === $ruled ? 'the rule from the start' : "changed on day offset $on" ) . ", room $r, $date";
			break;
		}
	}
	foreach ( $a as $text ) {
		$seen += substr_count( $text, $two );
		$red  += substr_count( $text, '"kind":"run"' );
	}
}
check( "$rooms rooms, 26 days each: no reading differs", array() === $bad, implode( ' | ', array_slice( $bad, 0, 4 ) ) );
check( '…and they had fluke doses and red lines in them', $seen > 100 && $red > 100, "$seen, $red" );

echo "7. Another QT start: what a changed schedule always does\n";
$swap = static function ( $start, $on, array $doses ) use ( $plain, $ruled ) {
	global $protocols;
	$protocols = Settings::save_protocols( $plain );
	$s         = fresh();
	group( $s, 511, 'Test Goby', 2, $start );
	$seen = array();
	for ( $n = 0; $n < 26; $n++ ) {
		$today    = Replay::add_days( $start, $n );
		$s->clock = $today . ' 15:00:00';
		if ( $n + 1 === $on ) {
			rr_save( $s, $ruled, $today );
		}
		others_done( $s, 5, $start, $today, $today );
		if ( asked_on( $s, 5, $today ) ) {
			$seen[] = $n + 1;
			if ( array() === $doses || in_array( $n + 1, $doses, true ) ) {
				fluke( $s, 5, $today );
			}
		}
		foreach ( m( $s, $today )['items'] as $item ) {
			if ( 'run' === $item['kind'] ) {
				$seen[] = 'red ' . $item['due']; // (The copper tests of a bath day that moved are not logged here.)
			}
		}
	}
	return $seen;
};
// QT start Friday 12-11: the rule is day 6 and day 12, the old schedule day 8 and day 14.
check( 'changed on day 3, before either: day 6 and day 12', array( 6, 12 ) === $swap( '2026-12-11', 3, array() ), json_encode( $swap( '2026-12-11', 3, array() ) ) );
check( 'changed on day 10, the first dose given on day 8: it is not asked again; the second 6 days after it, day 14', array( 8, 14 ) === $swap( '2026-12-11', 10, array() ), json_encode( $swap( '2026-12-11', 10, array() ) ) );
check( 'changed on day 16, both given: nothing more', array( 8, 14 ) === $swap( '2026-12-11', 16, array() ), json_encode( $swap( '2026-12-11', 16, array() ) ) );
check( 'changed on day 7, its Wednesday (day 6) gone by: no day already gone is asked or red; the next day of it, day 12, then 6 days later', array( 12, 18 ) === $swap( '2026-12-11', 7, array() ), json_encode( $swap( '2026-12-11', 7, array() ) ) );

/** The day number the bath and move is asked on, for a QT start on Friday 12-11 with the rule saved on day $on; the first dose given on day $gave (null = when it is asked). */
$bath_of = static function ( $on, $gave = null ) use ( $plain, $ruled ) {
	global $protocols;
	$protocols = Settings::save_protocols( $plain );
	$s         = fresh();
	$id        = group( $s, 511, 'Test Goby', 2, '2026-12-11' );
	$doses     = array();
	for ( $n = 1; $n <= 24; $n++ ) {
		$today    = Replay::add_days( '2026-12-11', $n - 1 );
		$s->clock = $today . ' 15:00:00';
		if ( $n === $on ) {
			rr_save( $s, $ruled, $today );
		}
		others_done( $s, 5, '2026-12-11', $today, $today );
		if ( asked_on( $s, 5, $today ) || $n === $gave ) {
			$doses[] = $n;
			fluke( $s, 5, $today );
		}
	}
	return array( $doses, 16 + (int) ( m( $s, Replay::add_days( '2026-12-11', 19 ) )['shift'][ $id ] ?? -99 ) );
};
check( 'saved on day 7, after its Wednesday: the doses on day 12 and 18, the bath on day 22 instead of 16', array( array( 12, 18 ), 22 ) === $bath_of( 7 ), json_encode( $bath_of( 7 ) ) );
check( 'saved ON its Wednesday, day 6: asked the day after, day 7, then day 13; the bath a day later', array( array( 7, 13 ), 17 ) === $bath_of( 6 ), json_encode( $bath_of( 6 ) ) );
check( '…given and logged on that Wednesday all the same: the second on day 12, the bath stays', array( array( 6, 12 ), 16 ) === $bath_of( 6, 6 ), json_encode( $bath_of( 6, 6 ) ) );
check( 'saved the day before: day 6 and 12, the bath stays', array( array( 6, 12 ), 16 ) === $bath_of( 5 ), json_encode( $bath_of( 5 ) ) );

echo "8. A schedule with a rule, changed back to day numbers: the same way back\n";
$protocols = Settings::save_protocols( $ruled );
$bad       = array();
foreach ( array( 5, 8, 10, 15 ) as $on ) {
	$texts = array();
	foreach ( array( $plain, $ruled ) as $to ) {
		$protocols = Settings::save_protocols( $ruled );
		$s         = fresh();
		$text      = array();
		group( $s, 511, 'Test Goby', 2, d( 2 ) );
		for ( $n = 1; $n < 20; $n++ ) {
			$today    = d( $n + 1 );
			$s->clock = $today . ' 15:00:00';
			if ( $n === $on ) {
				rr_save( $s, $to, $today );
			}
			$text[] = rr_day( $s, $today, false, false );
			others_done( $s, 5, d( 2 ), $today, $today );
			if ( 8 === $n || 14 === $n ) {
				fluke( $s, 5, $today );
			}
		}
		$texts[] = $text;
	}
	if ( $texts[0] !== $texts[1] ) {
		$bad[] = "day $on";
	}
}
check( 'a Wednesday start: nothing changes', array() === $bad, implode( ', ', $bad ) );

echo "9. A dose with a rule but no run: asked on its day, one red line when missed\n";
$extra                              = $plain;
$extra['templates']['14 Day CM']    = Protocol::normalize( array_merge( Protocol::seed(), array(
	array( 'label' => 'Test bath', 'kind' => 'other', 'day' => 1, 'where' => 'any', 'rule' => array( 'type' => 'weekday', 'weekday' => 5 ) ),
	array( 'label' => 'Test rinse', 'kind' => 'other', 'day' => 1, 'where' => 'any', 'rule' => array( 'type' => 'after', 'days' => 2, 'step' => 'Test bath' ) ),
) ) );
$protocols = Settings::save_protocols( $extra );
$s         = fresh();
group( $s, 511, 'Test Goby', 2, '2026-12-07' ); // Monday: Friday 12-11 is day 5, 12-13 day 7.
others_done( $s, 5, '2026-12-07', '2026-12-07', '2026-12-12' );
$m = m( $s, '2026-12-12' );
check( 'the day after: one line, for its own day', array( '2026-12-11' ) === array_values( array_unique( array_column( array_filter( $m['items'], static function ( $item ) {
	return 'Test bath' === $item['step'];
} ), 'due' ) ) ), json_encode( texts( $m ) ) );
$m = m( $s, '2026-12-14' );
check( 'the one that follows it: two days later', in_array( '2026-12-13', array_column( array_filter( $m['items'], static function ( $item ) {
	return 'Test rinse' === $item['step'];
} ), 'due' ), true ), json_encode( texts( $m ) ) );

echo "10. The bath day by a rule: who came into a running quarantine, and what is a past order\n";
// The fluke dose on the first Wednesday, 6 days later, the bath 2 days after that: QT start Monday 12-07 — day 3 and 9, the
// bath on day 11 (Thu 12-17). Its stored day is the latest, 16 (12-22): nothing here may read that one.
$bath_steps            = $ruled;
$steps                 = rr_owner_steps();
$steps[7]['rule']      = array( 'type' => 'after', 'days' => 2, 'step' => $two );
$bath_steps['templates']['14 Day CM'] = Protocol::normalize( $steps );
check( 'the bath is stored on day 16', 16 === $bath_steps['templates']['14 Day CM'][7]['day'] );
$protocols = Settings::save_protocols( $bath_steps );
$bad       = array();
foreach ( array( '2026-12-07' => '2026-12-17', '2026-12-09' => '2026-12-24', '2026-12-13' => '2026-12-24' ) as $start => $ends ) { // Mon day 11, Wed day 16, Sun day 12.
	foreach ( array( -1 => true, 0 => true, 1 => false, 2 => false ) as $off => $joins ) {
		$s   = fresh();
		$a   = group( $s, 511, 'Test Goby', 2, $start );
		$b   = group( $s, 512, 'Test Blenny', 2, Replay::add_days( $ends, $off ) );
		$got = isset( not_checked_of( m( $s, Replay::add_days( $ends, $off + 1 ) ) )[ $b ] );
		if ( $joins !== $got ) {
			$bad[] = "$start, the next batch on " . Replay::add_days( $ends, $off ) . ': ' . json_encode( $got );
		}
	}
}
check( 'the next batch came into a running quarantine up to the bath day of the OTHER batch\'s own QT start, not after it', array() === $bad, implode( ' | ', $bad ) );
foreach ( array( '2026-12-18' => true, '2026-12-17' => false ) as $since => $past ) {
	$s = fresh( array( 'since' => $since ) );
	$a = group( $s, 511, 'Test Goby', 2, '2026-12-07' );
	perfect( $s, 5, '2026-12-07', '2026-12-07', '2026-12-17', array(), false ); // The copper, no treatment.
	metro( $s, 5, '2026-12-08' );
	check( "missed steps counted from $since, the bath of 12-17 " . ( $past ? 'before it: a past order, no line' : 'not before it: judged' ), $past === ( array() === m( $s, '2026-12-19' )['items'] ), json_encode( texts( m( $s, '2026-12-19' ) ) ) );
}

echo "11. A schedule on a rule changed later: the days before it are still read on the group's own days\n";
/** Every screen, the red lines and the need on each day, for a Monday start that forgets some steps; the schedule is changed on day $on. */
$walked = static function ( array $from, array $to, $on, array $dosed ) use ( $plain ) {
	global $protocols;
	$one       = $plain;
	$two       = $plain;
	$one['templates']['14 Day CM'] = Protocol::normalize( $from );
	$two['templates']['14 Day CM'] = Protocol::normalize( $to );
	$protocols = Settings::save_protocols( $one );
	$s         = fresh();
	$texts     = array();
	group( $s, 511, 'Test Goby', 2, '2026-12-07' );
	for ( $n = 1; $n <= 24; $n++ ) {
		$today    = Replay::add_days( '2026-12-07', $n - 1 );
		$s->clock = $today . ' 15:00:00';
		if ( $n === $on ) {
			rr_save( $s, $two, $today );
		}
		$texts[ $today ] = array( rr_day( $s, $today, 0 === $n % 5, false ), array_column( m( $s, $today )['items'], 'due', 'step' ) );
		others_done( $s, 5, '2026-12-07', $today, $today );
		if ( in_array( $n, $dosed, true ) ) {
			fluke( $s, 5, $today );
		}
	}
	return $texts;
};
$extra_step = static function ( $label, $day, $rule = null ) {
	return array( 'label' => $label, 'kind' => 'other', 'day' => $day, 'where' => 'any' ) + ( null === $rule ? array() : array( 'rule' => $rule ) );
};
$with = static function ( array $more ) {
	return array_merge( Protocol::seed(), $more );
};
$friday = array( 'type' => 'weekday', 'weekday' => 5 ); // Day 5 for this group; stored as day 8.
$r      = $walked( $with( array( $extra_step( 'Test bath', 1, $friday ) ) ), $with( array( $extra_step( 'Test bath', 1, $friday ), $extra_step( 'Test rinse', 20 ) ) ), 10, array( 8, 14 ) );
check( 'forgotten on its Friday 12-11, the schedule changed on 12-16: the line is still the one of 12-11', '2026-12-11' === ( $r['2026-12-17'][1]['Test bath'] ?? '' ) && '2026-12-11' === ( $r['2026-12-14'][1]['Test bath'] ?? '' ), json_encode( $r['2026-12-17'][1] ) );
$bad = array();
$odd = static function ( $first, $second, $bath ) use ( $one, $two ) {
	$steps = Protocol::seed();
	foreach ( array( 5 => $first, 6 => $second, 7 => $bath ) as $at => $day ) {
		if ( is_array( $day ) ) {
			$steps[ $at ]['rule'] = $day;
		} else {
			$steps[ $at ]['day'] = $day;
		}
	}
	return $steps;
};
$wed  = array( 'type' => 'weekday', 'weekday' => 3 );
$six  = array( 'type' => 'after', 'days' => 6, 'step' => $one );
$then = array( 'type' => 'after', 'days' => 2, 'step' => $two );
foreach ( array(
	'two doses 11 days apart are no run (Wed, day 14)' => array( $odd( $wed, 14, 16 ), $odd( 3, 14, 16 ) ),
	'the bath by a rule'                               => array( $odd( $wed, $six, $then ), $odd( 3, 9, 11 ) ),
	'an extra step on the Friday'                      => array( $with( array( $extra_step( 'Test bath', 1, $friday ) ) ), $with( array( $extra_step( 'Test bath', 5 ) ) ) ),
) as $what => $pair ) {
	foreach ( array( array( 6, array( 3, 9 ) ), array( 10, array( 4 ) ), array( 12, array( 3, 14 ) ) ) as list( $on, $dosed ) ) {
		$same  = $walked( $pair[1], $pair[1], $on, $dosed );
		$tries = array(
			'the rule to its own days' => array( $walked( $pair[0], $pair[1], $on, $dosed ), $same ),
			'its own days to the rule' => array( $walked( $pair[1], $pair[0], $on, $dosed ), $same ),
		);
		if ( 10 === $on ) {
			$tries['taken out'] = array( $walked( $pair[0], Protocol::seed(), $on, $dosed ), $walked( $pair[1], Protocol::seed(), $on, $dosed ) );
			$tries['put in']    = array( $walked( Protocol::seed(), $pair[0], $on, $dosed ), $walked( Protocol::seed(), $pair[1], $on, $dosed ) );
		}
		foreach ( $tries as $how => $texts ) {
			foreach ( $texts[1] as $date => $text ) {
				if ( $text !== $texts[0][ $date ] ) {
					$bad[] = "$what, $how on day $on, doses on day " . implode( ', ', $dosed ) . ": $date";
					break;
				}
			}
		}
	}
}
check( 'a rule changed to its own day numbers and back, put in, taken out — doses on their day, late, far apart: every screen, every day, as with those day numbers', array() === $bad, count( $bad ) . ': ' . implode( ' | ', array_slice( $bad, 0, 5 ) ) );

echo "12. Two batches in one water, and only one has a run of it on its days\n";
// Wednesday and day 14: for a Wednesday start day 8 and 14, a run; for a Monday start day 3 and 14, 11 days apart, none.
$protocols = Settings::save_protocols( $plain );
$apart     = $plain;
$apart['templates']['14 Day CM'] = Protocol::normalize( $odd( $wed, 14, 16 ) );
$s         = fresh();
$b         = group( $s, 511, 'Test Goby', 2, '2026-12-07' ); // Monday. Its second dose, 12-20, is forgotten.
perfect( $s, 5, '2026-12-07', '2026-12-07', '2026-12-22', array( 'fluke@2026-12-20' ) );
$a         = group( $s, 512, 'Test Blenny', 2, '2026-12-23' ); // Wednesday, the day after the first batch's bath day.
perfect( $s, 5, '2026-12-23', '2026-12-23', '2026-12-26' );
$s->clock  = '2026-12-24 15:00:00';
rr_save( $s, $apart, '2026-12-24' );
$run       = m( $s, '2026-12-26' )['waters']['b5']['courses'][ $fk ];
check( 'the Wednesday batch runs it; the Monday batch keeps the broken run it had, marked as one that is not asked here', 'upcoming' === $run['per_group'][ $a ]['state'] && 'broken' === $run['per_group'][ $b ]['state'] && array( $b => true ) === ( $run['kept_of'] ?? null ) && empty( $run['kept'] ), json_encode( array( array_map( static function ( $walk ) {
	return $walk['state'];
}, $run['per_group'] ), $run['kept_of'] ?? null ) ) );
$said = implode( ' / ', texts( m( $s, '2026-12-26' ) ) );
check( '…its line says so, and To do asks the medication of nobody', false !== strpos( $said, 'dose 2 was due by 12-21-26' ) && false !== strpos( $said, 'nothing more of this run is asked there' ) && array() === asked_on( $s, 5, '2026-12-26' ), $said );
check( '…on 12-30 it is asked once, for the Wednesday batch', array( $one ) === asked_on( $s, 5, '2026-12-30' ), json_encode( asked_on( $s, 5, '2026-12-30' ) ) );

echo "13. A temporary tank's own treatment start, wherever a tank is read\n";
$tank_in = static function ( $s, $steps, $start ) {
	$s->insert_setup( array( 'tank_id' => tank_id( $s, 901 ), 'slot' => 1, 'name' => 'Hospital', 'kind' => 'quarantine', 'purpose' => 'test', 'gallons' => 30, 'template' => '14 Day CM', 'steps' => $steps, 'start_date' => $start ) );
};
// The shelf's need: nothing but a tank from Wednesday 12-09 — day 8 and 14, the last thing it asks.
$looked = static function ( array $steps ) use ( $tank_in ) {
	global $settings, $protocols, $fk;
	$s        = fresh();
	$s->clock = '2026-12-09 15:00:00';
	$tank_in( $s, $steps, '2026-12-09' );
	$out = array();
	foreach ( array( '2026-12-09', '2026-12-17', '2026-12-21', '2026-12-22', '2026-12-23' ) as $today ) {
		$s->clock = $today . ' 15:00:00';
		$s->room( $today, $settings, $protocols );
		$need  = Shelf_Need::look( $s->room_seen(), $today, $settings, $protocols, true, array( $fk ), Medications::from_settings( $settings ) );
		$out[] = $need['meds'][ $fk ];
	}
	return $out;
};
$fluke_only = static function ( array $steps ) {
	return array_values( array_intersect_key( $steps, array( 5 => 1, 6 => 1 ) ) );
};
$by_number  = $looked( $fluke_only( Protocol::seed() ) );
check( 'the need of a tank on day numbers: two doses, then one, then none', 5 === count( $by_number ) && $by_number[0] > 0 && $by_number[0] > $by_number[1] && $by_number[1] > 0 && $by_number[1] === $by_number[3] && 0.0 === (float) $by_number[4], json_encode( $by_number ) );
check_same( '…by the rule: the same', $by_number, $looked( $fluke_only( rr_owner_steps() ) ) );

// A past order: a tank from Monday 12-07, its bath by the rule on day 11 (12-17; stored as day 16, 12-22). A group with a
// QT start of its own (Wed 12-09) stood in it when missed steps began, and went to a building later.
foreach ( array( '2026-12-18' => true, '2026-12-17' => false ) as $since => $past ) {
	$s        = fresh( array( 'since' => $since ) );
	$s->clock = '2026-12-07 15:00:00';
	$tank_in( $s, $bath_steps['templates']['14 Day CM'], '2026-12-07' );
	$id       = group( $s, 901, 'Test Goby', 2, '2026-12-09' );
	$s->clock = '2026-12-18 15:00:00';
	move( $s, $id, 901, 511, '2026-12-18' );
	check( "missed steps counted from $since, the tank's bath of 12-17 " . ( $past ? 'before it: a past order, not on the list' : 'not before it: on the "Not checked" list' ), $past === ! isset( not_checked_of( m( $s, '2026-12-19' ) )[ $id ] ), json_encode( not_checked_of( m( $s, '2026-12-19' ) ) ) );
}

// Every water a group's clock is read with is on ITS days, but a tank's own are its own treatment start's.
$steps_on = new ReflectionMethod( Missed::class, 'water_steps_on' );
if ( PHP_VERSION_ID < 80100 ) {
	$steps_on->setAccessible( true );
}
$days_of = static function ( $start ) use ( $steps_on ) {
	$water = array( 'key' => 's1', 'type' => 'temp', 'steps' => rr_owner_steps(), 'area' => 'spa', 'quarantine' => true, 'start' => $start );
	return array_column( $steps_on->invoke( null, $water, Missed::option(), '2026-12-09' )['steps'], 'day', 'label' );
};
$tank_days = $days_of( '2026-12-07' );
$home_days = $days_of( '' );
check( 'read for a group on QT start Wed 12-09: a tank from Mon 12-07 has day 3 and 9, a building the group\'s day 8 and 14', array( 3, 9 ) === array( $tank_days[ $one ], $tank_days[ $two ] ) && array( 8, 14 ) === array( $home_days[ $one ], $home_days[ $two ] ), json_encode( array( $tank_days, $home_days ) ) );

fh_finish();
