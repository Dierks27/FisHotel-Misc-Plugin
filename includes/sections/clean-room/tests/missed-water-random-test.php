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
 * - nothing is held while copper is read every day;
 * - (round 2) "Count missed steps from today" pressed on a random day
 *   never changes a walk, a shift or a finish day — it only takes lines
 *   out of the red box;
 * - one red line per medication and kind in the water at most (round 3: a
 *   last-day line and a broken line may stand side by side, for different
 *   groups); a "Not done" on a dose's last day never hides the broken run
 *   that follows.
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

/** What no line that only decides what is listed may change: the walks, the shifts, the steps of today. */
function facts( array $m ) {
	$out = array(
		'shift' => $m['shift'],
		'steps' => $m['todo_steps'],
		'held'  => $m['held'],
	);
	foreach ( $m['waters'] as $key => $water ) {
		foreach ( $water['courses'] as $med => $run ) {
			$out[ $key . '|' . $med ] = $run['per_group'];
		}
	}
	return $out;
}

$settings  = Settings::get();
$protocols = Settings::protocols();
$meds      = array( 'metro', Courses::fluke_key() );
$move_day  = Line_Dates::move_day( $protocols['templates']['14 Day CM'] );
$names     = array( 'Test Goby', 'Test Blenny', 'Test Clownfish', 'Blue Test Wrasse' );
$tanks     = array( 511, 512, 513, 521 );

$runs         = 120;
$days_run     = 0;
$pressed_once = 0;
$skipped      = 0;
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
		// Every other week the groups share one QT day: a later QT day in the same water is a group that came into a
		// running quarantine, not judged (ROUND-5 B1) — those weeks check the first group with the others beside it.
		$start = Replay::add_days( $first, 0 === $g || 0 === $r % 2 ? 0 : mt_rand( 0, 9 ) );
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
		$in = array(
			'buildings' => $store->buildings(),
			'tanks'     => $room['tanks'],
			'protocols' => $protocols,
			'settings'  => $settings,
			'option'    => array( 'since' => '2026-11-01' ),
			'logs'      => $store->logs_since( Replay::add_days( $today, -Missed::READ_FLOOR ) ),
			'events'    => $store->clock_events( $ids ),
			'today'     => $today,
		);
		$m = Missed::room( $in );
		$days_run++;
		$water = $m['waters']['b5'] ?? null;
		if ( null === $water ) {
			continue;
		}
		// The button pressed on a random day up to today: the same walks, shifts and steps; fewer lines only.
		$pressed         = $in;
		$pressed['option'] = array(
			'since' => '2026-11-01',
			'reset' => Replay::add_days( $first, mt_rand( 0, $i ) ),
		);
		$p = Missed::room( $pressed );
		if ( facts( $p ) !== facts( $m ) ) {
			$note( "run $r $today: the button (" . $pressed['option']['reset'] . ') changed a walk, a shift or a step' );
		}
		if ( array_diff( array_column( $p['items'], 'id' ), array_column( $m['items'], 'id' ) ) ) {
			$note( "run $r $today: the button added a line" );
		}
		$pressed_once++;
		// One red line per medication and kind; a broken run is always said (no broken line is ever answered here).
		foreach ( $meds as $med ) {
			$lines  = array();
			$broken = false;
			foreach ( $m['items'] as $item ) {
				if ( 'run' === $item['kind'] && $med === $item['med'] ) {
					$lines[] = $item;
				}
			}
			foreach ( $water['courses'][ $med ]['per_group'] ?? array() as $walk ) {
				$broken = $broken || 'broken' === $walk['state'];
			}
			$states = array_column( $lines, 'state' );
			if ( count( $states ) !== count( array_unique( $states ) ) ) {
				$note( "run $r $today: " . count( $lines ) . " red lines of one kind for $med in one water" );
			}
			if ( $broken && ! in_array( 'broken', $states, true ) ) {
				$note( "run $r $today: a broken $med run with no broken line" );
			}
			// Sometimes "Not done" on a dose's last day (its own key; the broken line that may follow is another).
			$last_day = array_values( array_filter( $lines, static function ( $line ) {
				return 'last_day' === $line['state'];
			} ) );
			if ( $last_day && 0 === mt_rand( 0, 1 ) ) {
				// Answered for the groups of the line (round 3: an answer is stored per group).
				$store->log_building( 5, array( 'kind' => 'note', 'value' => null, 'note' => 'Not done: test' . Missed::marker( 'skip', 'b5', $last_day[0]['subject'], $last_day[0]['due'], Missed::members_extra( $last_day[0]['members'], $last_day[0]['due'] ) ), 'logged_at' => Store::site_noon_utc( $today ) ) );
				$skipped++;
			}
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

echo "Invented weeks: $runs waters, $days_run days read, $joined walks joined the water's rhythm, the button pressed $pressed_once times, $skipped last-day lines answered \"Not done\"\n";
ksort( $seen );
check( 'the weeks reach every state of a started run (upcoming, due, last day, broken, done)', array( 'broken', 'done', 'due', 'last_day', 'upcoming' ) === array_keys( $seen ), json_encode( array_keys( $seen ) ) );
check( 'one rhythm per water, never asked closer than the gap, the finish after the last needed dose, nothing held; the button changes no walk, shift or step; one red line per medication and kind; a broken run always said', ! $fail && $pressed_once > 0 && $skipped > 0, implode( "\n       ", $fail ) );

fh_finish();
