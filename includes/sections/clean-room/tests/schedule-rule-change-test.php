<?php
/**
 * A schedule changed to a day by a rule (0.46.41) in the middle of a
 * quarantine, once doses were given — the numbers the section's README and
 * the owner's steps name: saved between the two doses the bath moves, from
 * the day after the second one it does not; a batch that is not checked
 * for missed steps goes by the new days alone; and two batches in one
 * building a week apart.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/schedule-rule-change-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/missed-helpers.php';
require_once __DIR__ . '/schedule-rule-helpers.php';

use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;

$plain = Settings::protocols();
$ruled = $plain;
$ruled['templates']['14 Day CM'] = rr_owner_steps();

echo "1. Changed between the two doses: the bath moves; from the day after the second one it does not\n";
/** Seven batches, QT start Monday 12-07 to Sunday 12-13, dosed on the days given; the rule saved on day $on, after that day's work. Per start day: the bath day. */
$baths = static function ( $on, array $gave ) use ( $plain, $ruled ) {
	global $protocols;
	$out = array();
	for ( $w = 0; $w < 7; $w++ ) {
		$start     = Replay::add_days( '2026-12-07', $w );
		$protocols = Settings::save_protocols( $plain );
		$s         = fresh();
		$id        = group( $s, 511, 'Test Goby', 2, $start );
		for ( $n = 1; $n <= 20; $n++ ) {
			$today    = Replay::add_days( $start, $n - 1 );
			$s->clock = $today . ' 15:00:00';
			others_done( $s, 5, $start, $today, $today );
			if ( in_array( $n, $gave, true ) ) {
				if ( $n === max( $gave ) && ! asked_on( $s, 5, $today ) ) {
					$out['not asked'] = "start $start, day $n";
				}
				fluke( $s, 5, $today );
			} elseif ( asked_on( $s, 5, $today ) && $n > min( $gave ) && $n < max( $gave ) ) {
				$out['asked between'] = "start $start, day $n";
			}
			if ( $n === $on ) {
				rr_save( $s, $ruled, $today );
			}
		}
		$out[] = 16 + (int) ( m( $s, Replay::add_days( $start, 19 ) )['shift'][ $id ] ?? -99 );
	}
	return $out;
};
// (These are the numbers in the section's README. The bath counts from the second dose of the new plan.)
foreach ( array( 8, 9, 11, 14 ) as $on ) {
	check_same( "the first dose given on day 8, the rule saved on day $on: the second is on day 14, the bath on day 21, 22, 16, 17, 18, 19, 20 (QT start Mon to Sun)", array( 21, 22, 16, 17, 18, 19, 20 ), $baths( $on, array( 8, 14 ) ) );
}
foreach ( array( 15, 16 ) as $on ) {
	check_same( "saved on day $on, after both doses: the bath stays on day 16", array_fill( 0, 7, 16 ), $baths( $on, array( 8, 14 ) ) );
}
check_same( 'the doses two days late, day 10 and 16, saved the day after the second: the bath stays where the late doses put it, day 18', array_fill( 0, 7, 18 ), $baths( 17, array( 10, 16 ) ) );

echo "2. A batch that is not checked for missed steps goes by the new days alone\n";
/** The days it was asked (and given) the medication: it came into a quarantine already running; the rule saved on day $on, after that day's work. */
$unjudged = static function ( $on ) use ( $plain, $ruled ) {
	global $protocols;
	$out = array();
	for ( $w = 0; $w < 7; $w++ ) {
		$start     = Replay::add_days( '2026-12-07', $w );
		$protocols = Settings::save_protocols( $plain );
		$s         = fresh( array( 'since' => '2026-11-01' ) );
		$first     = Replay::add_days( $start, -12 );
		$s->clock  = $first . ' 12:00:00';
		group( $s, 511, 'Test Goby', 2, $first );
		$days = array();
		for ( $n = 1; $n <= 20; $n++ ) {
			$today    = Replay::add_days( $start, $n - 1 );
			$s->clock = $today . ' 15:00:00';
			if ( 1 === $n ) {
				$id = group( $s, 512, 'Test Wrasse', 2, $today );
			}
			others_done( $s, 5, $start, $today, $today );
			if ( asked_on( $s, 5, $today ) ) {
				$days[] = $n;
				fluke( $s, 5, $today );
			}
			if ( $n === $on ) {
				rr_save( $s, $ruled, $today );
			}
		}
		$out[] = isset( not_checked_of( m( $s, Replay::add_days( $start, 9 ) ) )[ $id ] ) ? $days : 'checked';
	}
	return $out;
};
check_same( 'its first dose on day 8, the rule saved that day: the second is asked on day 9 (QT start Mon), never (Tue), 14, 13, 12, 11, 10 (Wed to Sun)', array( array( 8, 9 ), array( 8 ), array( 8, 14 ), array( 8, 13 ), array( 8, 12 ), array( 8, 11 ), array( 8, 10 ) ), $unjudged( 8 ) );
check_same( '…saved the day after its second dose: as it was', array_fill( 0, 7, array( 8, 14 ) ), $unjudged( 15 ) );

echo "3. Two batches in one building, a week apart\n";
$protocols = Settings::save_protocols( $ruled );
$got       = array();
foreach ( array( 1, 2, 7, 8, 9 ) as $apart ) {
	$s        = fresh( array( 'since' => '2026-11-01' ) );
	$days     = array();
	for ( $n = 0; $n < 26; $n++ ) {
		$today    = Replay::add_days( '2026-12-07', $n ); // A Monday.
		$s->clock = $today . ' 15:00:00';
		if ( 0 === $n || $apart === $n ) {
			group( $s, 0 === $n ? 511 : 512, 0 === $n ? 'Test Goby' : 'Test Wrasse', 2, $today );
		}
		others_done( $s, 5, '2026-12-07', $today, $today );
		if ( asked_on( $s, 5, $today ) ) {
			$days[] = substr( $today, 5 );
			fluke( $s, 5, $today );
		}
	}
	$got[ $apart ] = implode( ' ', $days );
}
check_same( 'the first one QT start Mon 12-07: the next batch 2 to 8 days later has its first dose on Wed 12-16, the day after the first batch\'s second (Tue 12-15)', array(
	1 => '12-09 12-15',
	2 => '12-09 12-15 12-16 12-22',
	7 => '12-09 12-15 12-16 12-22',
	8 => '12-09 12-15 12-16 12-22',
	9 => '12-09 12-15 12-23 12-29',
), $got );

fh_finish();
