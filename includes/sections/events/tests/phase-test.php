<?php
/**
 * Phases and the shop clock: a contest closing at 9:00 PM shop time is
 * open at 8:59 PM and closed at 9:00 and 9:01 PM — in a named zone
 * (America/Chicago), in a bare UTC−6 offset, and across a change to
 * daylight saving time; upcoming before `from` 00:00; started with a
 * commit; decided with a record (whatever the clock says). Also
 * Core\Clock: at(), shown(), zone_words(), is_utc_zero(), utc().
 *
 * Run from the plugin root:  php includes/sections/events/tests/phase-test.php
 */

require_once __DIR__ . '/core-fixtures.php';

use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Contest_Store;

$fh_c     = array(
	'from'      => '2031-01-05',
	'to'        => '2031-01-07',
	'closes_at' => '2031-01-07 21:00',
);
$fh_empty = array( 'input' => array(), 'commit' => null, 'record' => null, 'phase' => '' );
$fh_phase = function ( $c, $at, $state = null ) use ( $fh_empty ) {
	return Contest_Store::phase( $c, $state ? $state : $fh_empty, $at instanceof DateTimeImmutable ? $at : Clock::at( $at ) );
};

foreach ( array( 'America/Chicago' => 'America/Chicago', 'UTC−6 offset' => -6 ) as $fh_label => $fh_z ) {
	fh_zone( $fh_z );
	echo "1. 9 PM in $fh_label\n";
	check( '8:59 PM: open', 'open' === $fh_phase( $fh_c, '2031-01-07 20:59' ) );
	check( '9:00 PM: closed', 'closed' === $fh_phase( $fh_c, '2031-01-07 21:00' ) );
	check( '9:01 PM: closed', 'closed' === $fh_phase( $fh_c, '2031-01-07 21:01' ) );
	check( 'the same instant given in UTC (02:59Z): open; 03:00Z: closed', 'open' === $fh_phase( $fh_c, new DateTimeImmutable( '2031-01-08T02:59:00Z' ) ) && 'closed' === $fh_phase( $fh_c, new DateTimeImmutable( '2031-01-08T03:00:00Z' ) ) );
	check( 'upcoming until `from` 00:00 (23:59 the day before)', 'upcoming' === $fh_phase( $fh_c, '2031-01-04 23:59' ) );
	check( 'open at `from` 00:00', 'open' === $fh_phase( $fh_c, '2031-01-05 00:00' ) );
}

echo "2. Across the change to daylight saving time (America/Chicago, 03-09-31)\n";
fh_zone( 'America/Chicago' );
$fh_dst = array(
	'from'      => '2031-03-07',
	'to'        => '2031-03-09',
	'closes_at' => '2031-03-09 21:00',
);
check( '9 PM CDT is 02:00Z: 01:59Z open', 'open' === $fh_phase( $fh_dst, new DateTimeImmutable( '2031-03-10T01:59:00Z' ) ) );
check( '02:00Z closed (a fixed −6 would have said 03:00Z)', 'closed' === $fh_phase( $fh_dst, new DateTimeImmutable( '2031-03-10T02:00:00Z' ) ) );
check( 'shown in CDT', '03-09-31 9:00 PM CDT' === Clock::shown( Clock::at( '2031-03-09 21:00' ) ), Clock::shown( Clock::at( '2031-03-09 21:00' ) ) );

echo "3. started and decided\n";
check( 'a commit and no record: started (even before closing)', 'started' === $fh_phase( $fh_c, '2031-01-06 10:00', array( 'input' => array(), 'commit' => array( 'seed' => 'x' ), 'record' => null, 'phase' => '' ) ) );
check( 'a record: decided (even before `from`)', 'decided' === $fh_phase( $fh_c, '2031-01-01 10:00', array( 'input' => array(), 'commit' => null, 'record' => array( 'v' => 1 ), 'phase' => '' ) ) );
check( 'a record and a commit: decided', 'decided' === $fh_phase( $fh_c, '2031-01-08 10:00', array( 'input' => array(), 'commit' => array( 'seed' => 'x' ), 'record' => array( 'v' => 1 ), 'phase' => '' ) ) );
check( 'a broken closes_at: closed, never open for good', 'closed' === $fh_phase( array( 'from' => '2031-01-05', 'to' => '2031-01-07', 'closes_at' => 'soon' ), '2031-01-06 10:00' ) );
check( 'no `from`: open until closes_at', 'open' === $fh_phase( array( 'closes_at' => '2031-01-07 21:00' ), '2030-12-01 10:00' ) );

echo "4. The clock\n";
fh_zone( 'America/Chicago' );
check( 'at(): Y-m-d H:i in the shop zone', '2031-01-07T21:00:00-06:00' === Clock::at( '2031-01-07 21:00' )->format( 'c' ) );
check( 'at(): nonsense is null', null === Clock::at( '2031-02-30 21:00' ) && null === Clock::at( '' ) && null === Clock::at( '9 PM' ) );
check( 'shown(): 01-07-31 9:00 PM CST', '01-07-31 9:00 PM CST' === Clock::shown( Clock::at( '2031-01-07 21:00' ) ), Clock::shown( Clock::at( '2031-01-07 21:00' ) ) );
check( 'shown() of a UTC time: turned into shop time', '01-07-31 9:00 PM CST' === Clock::shown( new DateTimeImmutable( '2031-01-08T03:00:00Z' ) ) );
check( 'shown(): midnight and noon', '01-08-31 12:00 AM CST' === Clock::shown( Clock::at( '2031-01-08 00:00' ) ) && '01-08-31 12:05 PM CST' === Clock::shown( Clock::at( '2031-01-08 12:05' ) ) );
check( 'utc(): 2031-01-08T03:00:00Z', '2031-01-08T03:00:00Z' === Clock::utc( Clock::at( '2031-01-07 21:00' ) ) );
check( 'from_utc(): back in shop time', '2031-01-07 21:00' === Clock::from_utc( '2031-01-08T03:00:00Z' )->format( 'Y-m-d H:i' ) && null === Clock::from_utc( 'nope' ) );
Clock::freeze( Clock::at( '2031-01-07 20:00' ) );
check( 'zone_words(): CST for a named zone (in January)', 'CST' === Clock::zone_words() );
check( 'now(): in the shop zone (frozen for tests)', '2031-01-07 20:00' === Clock::now()->format( 'Y-m-d H:i' ) && 'America/Chicago' === Clock::now()->getTimezone()->getName() );
check( 'is_utc_zero(): no', false === Clock::is_utc_zero() );
fh_zone( -6 );
check( 'an offset: UTC−6 (with a real minus sign)', "UTC\u{2212}6" === Clock::zone_words() );
check( 'shown() in an offset zone', "01-07-31 9:00 PM UTC\u{2212}6" === Clock::shown( Clock::at( '2031-01-07 21:00' ) ) );
fh_zone( 5.5 );
check( 'UTC+5:30', 'UTC+5:30' === Clock::zone_words() );
fh_zone( 0 );
check( 'offset 0: is_utc_zero() yes, the words "UTC"', true === Clock::is_utc_zero() && 'UTC' === Clock::zone_words() );
fh_zone( 'UTC' );
check( 'the named zone UTC: is_utc_zero() yes', true === Clock::is_utc_zero() );
fh_zone( 'Europe/London' );
check( 'a named zone that is at +0 in winter is a real choice: not UTC zero', false === Clock::is_utc_zero() );
foreach ( array( 'UCT', 'Etc/UCT', 'Etc/GMT+0', 'Etc/GMT-0', 'Etc/GMT0', 'Etc/Greenwich', 'Etc/Universal', 'Etc/Zulu' ) as $fh_z ) {
	fh_zone( $fh_z );
	check( "the zone $fh_z (another name for UTC): is_utc_zero() yes", true === Clock::is_utc_zero() );
}
Clock::freeze( null );
fh_zone( 'America/Chicago' );

echo "5. at() reads what a browser sends\n";
check( 'a datetime-local value with seconds (2031-01-07T21:00:00)', '2031-01-07T21:00:00-06:00' === ( Clock::at( '2031-01-07T21:00:00' ) ? Clock::at( '2031-01-07T21:00:00' )->format( 'c' ) : '' ) && '2031-01-07T21:00:30-06:00' === ( Clock::at( '2031-01-07 21:00:30' ) ? Clock::at( '2031-01-07 21:00:30' )->format( 'c' ) : '' ) );
check( 'a one-digit hour (2031-01-07 9:00)', '2031-01-07T09:00:00-06:00' === ( Clock::at( '2031-01-07 9:00' ) ? Clock::at( '2031-01-07 9:00' )->format( 'c' ) : '' ) );
check( 'still refused: 24:00, 21:60, seconds of 60, a missing minute', null === Clock::at( '2031-01-07 24:00' ) && null === Clock::at( '2031-01-07 21:60' ) && null === Clock::at( '2031-01-07 21:00:60' ) && null === Clock::at( '2031-01-07 21' ) );
check( 'unfrozen: now() is the real time', abs( Clock::now()->getTimestamp() - time() ) < 5 );

fh_finish();
