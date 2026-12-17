<?php
/**
 * Missed steps (0.46.39): one water, several groups, invented weeks. Each
 * day the shop doses a run medication when any group's run asks for it
 * (due, or late) — and sometimes forgets. Whatever the history, in one
 * water:
 * - the groups that are running a medication all wait for the same next
 *   day (one rhythm, never two due days);
 * - the water is never asked to dose closer than the gap;
 * - every group's finish (its bath and move) comes after the last needed
 *   dose of each of its runs, and never moves for an extra dose;
 * - nothing is held while copper is read every day.
 *
 * Seeded, so a failure is the same every run.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/missed-water-random-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Courses;
use FisHotel\Misc\Sections\Clean_Room\Line_Dates;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

mt_srand( 4639 );

$settings  = Settings::get();
$protocols = Settings::protocols();
$meds      = array( 'metro', Courses::fluke_key() );
$move_day  = Line_Dates::move_day( $protocols['templates']['14 Day CM'] );
$names     = array( 'Test Goby', 'Test Blenny', 'Test Clownfish', 'Blue Test Wrasse' );
$tanks     = array( 511, 512, 513, 521 );

$runs     = 120;
$days_run = 0;
$seen     = array();
$joined   = 0;
$fail     = array();
$note     = static function ( $what ) use ( &$fail ) {
	if ( count( $fail ) < 10 ) {
		$fail[] = $what;
	}
};

for ( $r = 0; $r < $runs; $r++ ) {
	$store        = new Fake_Store();
	$store->clock = '2026-11-20 18:00:00';
	$groups       = array();
	$count        = mt_rand( 1, 3 );
	$first        = '2026-12-01';
	for ( $g = 0; $g < $count; $g++ ) {
		$start = Replay::add_days( $first, 0 === $g ? 0 : mt_rand( 0, 9 ) );
		$tank  = $tanks[ $g ];
		$id    = $store->create_stay( array( 'species' => $names[ $g ], 'checkin_date' => $start, 'tank_id' => (int) $store->tank_by_number( $tank )['id'] ) );
		$store->record_event( $id, array( 'type' => 'arrival', 'qty' => 2, 'to_tank_id' => (int) $store->tank_by_number( $tank )['id'], 'event_at' => Store::site_noon_utc( $start ) ), $start, $settings );
		$groups[ $id ] = $start;
	}
	$forget = mt_rand( 0, 30 ) / 100; // How often a due dose is forgotten that day.
	$dosed  = array();
	for ( $i = 0; $i < 28; $i++ ) {
		$today = Replay::add_days( $first, $i );
		$store->log_building( 5, array( 'kind' => 'copper', 'value' => 2.4, 'note' => '', 'logged_at' => Store::site_noon_utc( $today ) ) );
		$room = $store->room( $today, $settings, $protocols );
		$ids  = array();
		foreach ( $room['tanks'] as $tank ) {
			foreach ( $tank['occupants'] as $stay ) {
				$ids[] = (int) $stay['id'];
			}
		}
		$m = Missed::room(
			array(
				'buildings' => $store->buildings(),
				'tanks'     => $room['tanks'],
				'protocols' => $protocols,
				'settings'  => $settings,
				'option'    => array( 'since' => '2026-11-01' ),
				'logs'      => $store->logs_since( Replay::add_days( $today, -Missed::READ_FLOOR ) ),
				'events'    => $store->clock_events( $ids ),
				'today'     => $today,
			)
		);
		$days_run++;
		$water = $m['waters']['b5'] ?? null;
		if ( null === $water ) {
			continue;
		}
		if ( $water['held'] ) {
			$note( "run $r $today: held although copper is read every day" );
		}
		foreach ( $meds as $med ) {
			$walks = $water['courses'][ $med ]['per_group'] ?? array();
			$next  = array();
			$ask   = false;
			foreach ( $walks as $stay_id => $walk ) {
				$seen[ $walk['state'] ] = true;
				if ( '' !== $walk['join'] ) {
					$joined++;
				}
				if ( in_array( $walk['state'], array( 'upcoming', 'due', 'last_day' ), true ) && array() !== $walk['counted'] ) {
					$next[ $walk['next_due'] ] = true;
				}
				if ( in_array( $walk['state'], array( 'due', 'last_day', 'broken' ), true ) ) {
					$ask = true;
				}
				// The finish comes after the last needed dose, extras or not.
				$finish = Replay::add_days( $groups[ $stay_id ], $move_day - 1 + (int) $m['shift'][ $stay_id ] );
				if ( strcmp( $finish, (string) $walk['projected_last'] ) <= 0 ) {
					$note( "run $r $today: group $stay_id finishes $finish, not after its last needed $med dose " . $walk['projected_last'] );
				}
				foreach ( $walk['extras'] as $extra ) {
					if ( strcmp( $extra['date'], $finish ) >= 0 ) {
						$note( "run $r $today: an extra on or after the finish" );
					}
				}
			}
			if ( count( $next ) > 1 ) {
				$note( "run $r $today: $med has two next days in one water: " . implode( ', ', array_keys( $next ) ) );
			}
			if ( $ask && mt_rand( 0, 99 ) / 100 >= $forget ) {
				$last = isset( $dosed[ $med ] ) ? end( $dosed[ $med ] ) : '';
				$rule = Courses::rule( $med );
				if ( '' !== $last && Courses::apart( $last, $today ) < (int) $rule['gap'] ) {
					$note( "run $r $today: $med asked for " . Courses::apart( $last, $today ) . ' day(s) after the last dose' );
				}
				$store->log_building( 5, array( 'kind' => 'dose', 'value' => 1, 'note' => Protocol::dose_text( $med, 1, 'g' ), 'logged_at' => Store::site_noon_utc( $today ) ) );
				$dosed[ $med ][] = $today;
			}
		}
	}
}

echo "Invented weeks: $runs waters, $days_run days read, $joined walks joined the water's rhythm\n";
ksort( $seen );
check( 'the weeks reach every state of a started run (upcoming, due, last day, broken, done) and groups join', array( 'broken', 'done', 'due', 'last_day', 'upcoming' ) === array_keys( $seen ) && $joined > 0, json_encode( array_keys( $seen ) ) );
check( 'one rhythm per water, never asked closer than the gap, the finish after the last needed dose, nothing held', ! $fail, implode( "\n       ", $fail ) );

fh_finish();
