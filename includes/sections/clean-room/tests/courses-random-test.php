<?php
/**
 * Medication runs (0.46.39, Courses::run()) against thousands of invented
 * dose histories. A second, deliberately plain walk written here — day by
 * day, on whole day numbers, no shortcuts — must give the same answer for
 * every history, and the rules must hold whatever the history:
 * - inside a counted run, two doses are never closer than the gap and
 *   never further apart than the slack;
 * - a new run starts only after a gap larger than the slack;
 * - one group has one next due day, never two; the dose due next is never
 *   past the run's length;
 * - the shift is never below 0, and never smaller when the last counted
 *   dose comes a day later (neither run broken);
 * - the finish (the last needed dose) is never before the last needed
 *   dose: projected ≥ the last counted dose, and an extra is never part
 *   of the run;
 * - a dose closer than the gap, or the same day twice, changes nothing;
 * - one more day with no new dose never takes anything back.
 *
 * Seeded, so a failure is the same every run.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/courses-random-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Courses;
use FisHotel\Misc\Sections\Clean_Room\Replay;

mt_srand( 4610039 );

const EPOCH = '2026-01-01';

function day_of( $ymd ) {
	return (int) ( ( strtotime( $ymd . ' 00:00:00 UTC' ) - strtotime( EPOCH . ' 00:00:00 UTC' ) ) / 86400 );
}

function ymd_of( $n ) {
	return gmdate( 'Y-m-d', strtotime( EPOCH . ' 00:00:00 UTC' ) + $n * 86400 );
}

/**
 * The plain walk: whole day numbers, one day at a time from the start to
 * today. Written apart from Courses::run() on purpose.
 */
function naive( array $rule, array $plan, $start, array $doses, $today, $fence, $join, $finish ) {
	$gap    = $rule['gap'];
	$slack  = $rule['slack'];
	$needed = $plan['needed'];
	$s      = day_of( $start );
	$t_end  = day_of( $today );
	$f      = '' === $fence ? null : day_of( $fence );

	$on = array();
	foreach ( $doses as $x ) {
		$on[ day_of( $x ) ] = true;
	}

	$first   = $s + $plan['days'][0] - 1;
	$p_last  = $s + $plan['days'][ $needed - 1 ] - 1;
	$due     = '' === $join ? $first : day_of( $join );
	$ok      = $due + ( $slack - $gap );
	$last    = null;
	$count   = 0;
	$run     = 1;
	$counted = array();
	$late    = array();
	$runlate = 0;
	$breaks  = 0;

	$t = $s;
	for ( ; $t <= $t_end && $count < $needed; $t++ ) {
		// Every window that is over (yesterday or before) and before the fence, with no dose: assumed.
		while ( $count < $needed && null !== $f && $ok < $f && $ok < $t ) {
			$counted[] = array( $due, 'assumed', $run );
			$last      = $due;
			$count++;
			$due = $last + $gap;
			$ok  = $last + $slack;
		}
		if ( $count >= $needed ) {
			break;
		}
		if ( empty( $on[ $t ] ) ) {
			continue;
		}
		if ( null !== $last && $t - $last < $gap ) {
			continue;
		}
		if ( $t <= $ok ) {
			if ( null !== $last && $t - $last > $gap ) {
				$late[] = $t;
				$runlate++;
			}
			$count++;
		} else {
			if ( null !== $last ) {
				$run++;
				$breaks++;
			}
			$count   = 1;
			$runlate = 0;
		}
		$counted[] = array( $t, 'logged', $run );
		$last      = $t;
		$due       = $t + $gap;
		$ok        = $t + $slack;
	}
	// Past today, windows before the fence (the fence is never after today here).
	while ( $count < $needed && null !== $f && $ok < $f && $ok < $t_end + 1 ) {
		$counted[] = array( $due, 'assumed', $run );
		$last      = $due;
		$count++;
		$due = $last + $gap;
		$ok  = $last + $slack;
	}

	if ( $count >= $needed ) {
		$state = 'done';
		$n     = $needed;
		$proj  = $last;
	} elseif ( $s > $t_end ) {
		$state = 'waiting';
		$n     = 1;
		$proj  = $p_last;
	} else {
		$n = $count + 1;
		if ( $due > $t_end ) {
			$state = 'upcoming';
			$proj  = $due + ( $needed - $n ) * $gap;
		} elseif ( $due === $t_end ) {
			$state = 'due';
			$proj  = $t_end + ( $needed - $n ) * $gap;
		} elseif ( $t_end <= $ok ) {
			$state = 'last_day';
			$proj  = $t_end + ( $needed - $n ) * $gap;
		} else {
			$state = 'broken';
			$n     = 1;
			$proj  = $t_end + ( $needed - 1 ) * $gap;
		}
	}

	$extras = array();
	$cur    = $proj;
	$want   = $plan['planned_extras'] + ( $rule['extra'] ? $runlate : 0 );
	for ( $k = 0; $k < $want; $k++ ) {
		$given = null;
		if ( 'done' === $state ) {
			for ( $x = $cur + $gap; $x <= $cur + $slack && $x <= $t_end; $x++ ) {
				if ( ! empty( $on[ $x ] ) ) {
					$given = $x;
					break;
				}
			}
		}
		$cur = null !== $given ? $given : $cur + $gap;
		if ( '' === $finish || $cur < day_of( $finish ) ) {
			$extras[] = ymd_of( $cur ) . ( $k < $plan['planned_extras'] ? ' planned' : ' offered' ) . ( null !== $given ? ' given' : '' );
		}
	}

	$out = array();
	foreach ( $counted as $c ) {
		$out[] = ymd_of( $c[0] ) . ' ' . $c[1] . ' ' . $c[2];
	}
	return array(
		'state'   => $state,
		'n'       => $n,
		'run_no'  => $run,
		'counted' => $out,
		'late'    => array_map( 'ymd_of', $late ),
		'breaks'  => $breaks,
		'proj'    => ymd_of( $proj ),
		'shift'   => max( 0, $proj - $p_last ),
		'extras'  => $extras,
	);
}

function shape( array $r ) {
	$counted = array();
	foreach ( $r['counted'] as $c ) {
		$counted[] = $c['date'] . ' ' . $c['how'] . ' ' . $c['run'];
	}
	$extras = array();
	foreach ( $r['extras'] as $e ) {
		$extras[] = $e['date'] . ' ' . $e['kind'] . ( $e['given'] ? ' given' : '' );
	}
	return array(
		'state'   => $r['state'],
		'n'       => $r['n'],
		'run_no'  => $r['run_no'],
		'counted' => $counted,
		'late'    => $r['late'],
		'breaks'  => count( $r['breaks'] ),
		'proj'    => $r['projected_last'],
		'shift'   => $r['shift'],
		'extras'  => $extras,
	);
}

function random_case() {
	$pick = mt_rand( 0, 3 );
	if ( 0 === $pick ) {
		$rule = Courses::rule( 'metro' );
	} elseif ( 1 === $pick ) {
		$rule = Courses::rule( Courses::fluke_key() );
	} else {
		$gap  = mt_rand( 1, 4 );
		$rule = array(
			'gap'      => $gap,
			'slack'    => $gap + mt_rand( 0, 2 ),
			'run'      => mt_rand( 1, 6 ),
			'late_red' => (bool) mt_rand( 0, 1 ),
			'extra'    => (bool) mt_rand( 0, 1 ),
		);
	}
	// A plan that fits: first day 1–8, then gap to slack apart, as many as the run or a few more.
	$count = $rule['run'] + mt_rand( 0, 2 );
	$days  = array( mt_rand( 1, 8 ) );
	while ( count( $days ) < $count ) {
		$days[] = end( $days ) + mt_rand( $rule['gap'], $rule['slack'] );
	}
	$needed = min( $rule['run'], $count );
	$plan   = array(
		'key'            => 'x',
		'days'           => $days,
		'labels'         => array_fill( 0, $count, 'X' ),
		'needed'         => $needed,
		'planned_extras' => $count - $needed,
		'fits'           => true,
	);
	$start = ymd_of( day_of( '2026-12-01' ) + mt_rand( -3, 3 ) );
	$doses = array();
	$at    = day_of( $start ) + mt_rand( -3, 4 );
	while ( $at < day_of( $start ) + 40 ) {
		$doses[] = ymd_of( $at );
		if ( 0 === mt_rand( 0, 9 ) ) {
			$doses[] = ymd_of( $at ); // The same day twice.
		}
		$at += mt_rand( 0, 6 );
	}
	shuffle( $doses );
	$today  = ymd_of( day_of( $start ) + mt_rand( -2, 40 ) );
	$fence  = 0 === mt_rand( 0, 2 ) ? '' : ymd_of( mt_rand( day_of( '2026-11-01' ), day_of( $today ) ) );
	$join   = 0 === mt_rand( 0, 2 ) ? ymd_of( day_of( $start ) + mt_rand( 0, 3 ) ) : '';
	$finish = 0 === mt_rand( 0, 1 ) ? '' : ymd_of( day_of( $start ) + end( $days ) + mt_rand( 0, 8 ) );
	return array( $rule, $plan, $start, $doses, $today, $fence, $join, $finish );
}

$cases    = 3000;
$failures = array();
$note     = function ( $what, $case, $detail = '' ) use ( &$failures ) {
	if ( count( $failures ) < 12 ) {
		$failures[] = $what . ': ' . json_encode( $case ) . ( '' !== $detail ? ' → ' . $detail : '' );
	} else {
		$failures[] = $what;
	}
};
$agree = 0;
$tally = array();

for ( $c = 0; $c < $cases; $c++ ) {
	$case = random_case();
	list( $rule, $plan, $start, $doses, $today, $fence, $join, $finish ) = $case;
	$r     = Courses::run( $rule, $plan, $start, $doses, $today, $fence, $join, $finish );
	$got   = shape( $r );
	$want  = naive( $rule, $plan, $start, $doses, $today, $fence, $join, $finish );
	$tally[ $got['state'] ] = ( $tally[ $got['state'] ] ?? 0 ) + 1;
	if ( $got === $want ) {
		$agree++;
	} else {
		$note( 'differs from the plain walk', $case, json_encode( $got ) . ' vs ' . json_encode( $want ) );
	}

	// Gaps inside a counted run: gap ≤ apart ≤ slack; a new run only after more than the slack.
	$prev = null;
	foreach ( $r['counted'] as $row ) {
		if ( null !== $prev ) {
			$apart = Courses::apart( $prev['date'], $row['date'] );
			if ( $row['run'] === $prev['run'] && ( $apart < $rule['gap'] || $apart > $rule['slack'] ) ) {
				$note( 'a gap inside a run outside the rule', $case, $prev['date'] . ' → ' . $row['date'] );
			}
			if ( $row['run'] !== $prev['run'] && $apart <= $rule['slack'] ) {
				$note( 'a new run without a gap past the slack', $case );
			}
		}
		$prev = $row;
	}
	// One next due day, a dose number within the run.
	if ( $r['n'] < 1 || $r['n'] > $r['needed'] ) {
		$note( 'n out of the run', $case, (string) $r['n'] );
	}
	if ( 'done' !== $r['state'] && 'waiting' !== $r['state'] && ! Replay::is_date( $r['next_due'] ) ) {
		$note( 'no next due day while running', $case );
	}
	// The finish follows the last needed dose: never before it; shift never below 0.
	if ( $r['shift'] < 0 || ( '' !== $r['last'] && strcmp( $r['projected_last'], $r['last'] ) < 0 ) ) {
		$note( 'a finish before the last needed dose, or a negative shift', $case );
	}
	if ( 'done' === $r['state'] ) {
		$in_run = 0;
		foreach ( $r['counted'] as $row ) {
			if ( $row['run'] === $r['run_no'] ) {
				$in_run++;
			}
		}
		if ( $in_run !== $r['needed'] || $r['last'] !== $r['projected_last'] ) {
			$note( 'done without the needed doses in its run', $case );
		}
	}
	foreach ( $r['extras'] as $extra ) {
		if ( strcmp( $extra['date'], $r['projected_last'] ) <= 0 || ( Replay::is_date( $finish ) && strcmp( $extra['date'], $finish ) >= 0 ) ) {
			$note( 'an extra inside the run or not before the finish', $case );
		}
	}

	// The same day twice changes nothing.
	$twice = Courses::run( $rule, $plan, $start, array_merge( $doses, $doses ), $today, $fence, $join, $finish );
	if ( shape( $twice ) !== $got ) {
		$note( 'duplicate rows changed the answer', $case );
	}

	// A dose closer than the gap after a counted logged dose changes nothing (gap 2 or more).
	if ( $rule['gap'] >= 2 && $r['counted'] ) {
		$pickc = $r['counted'][ mt_rand( 0, count( $r['counted'] ) - 1 ) ];
		if ( 'logged' === $pickc['how'] ) {
			$extra_day = Replay::add_days( $pickc['date'], mt_rand( 1, $rule['gap'] - 1 ) );
			if ( strcmp( $extra_day, $today ) <= 0 && ! in_array( $extra_day, $doses, true ) ) {
				// Only when no later dose of the list would be read differently: the next listed dose is
				// at least gap after the counted one anyway (the extra sits strictly between them).
				$more = Courses::run( $rule, $plan, $start, array_merge( $doses, array( $extra_day ) ), $today, $fence, $join, $finish );
				if ( shape( $more ) !== $got ) {
					$note( 'a dose closer than the gap changed the answer', $case, $extra_day );
				}
			}
		}
	}

	// One more day with no new dose takes nothing back: the same doses counted, the shift not smaller.
	$later = Courses::run( $rule, $plan, $start, $doses, Replay::add_days( $today, 1 ), $fence, $join, $finish );
	$tomorrow_dose = in_array( Replay::add_days( $today, 1 ), $doses, true );
	if ( ! $tomorrow_dose && ( $later['counted'] !== $r['counted'] || $later['shift'] < $r['shift'] ) ) {
		$note( 'one more day took something back', $case, json_encode( shape( $later ) ) );
	}

	// The last dose a day later (still not after today): the shift is never smaller.
	$sorted = array_values( array_unique( $doses ) );
	sort( $sorted );
	$in = array_values(
		array_filter(
			$sorted,
			static function ( $x ) use ( $start, $today ) {
				return strcmp( $x, $start ) >= 0 && strcmp( $x, $today ) < 0;
			}
		)
	);
	$last_logged = '';
	foreach ( $r['counted'] as $row ) {
		if ( 'logged' === $row['how'] ) {
			$last_logged = $row['date'];
		}
	}
	// The last dose up to today, when it is a counted one (a dose that was not counted can, moved, become one).
	if ( $in && end( $in ) === $last_logged ) {
		$moved_from = end( $in );
		$moved_to   = Replay::add_days( $moved_from, 1 );
		if ( ! in_array( $moved_to, $sorted, true ) && 'waiting' !== $r['state'] ) {
			$delayed = array();
			foreach ( $sorted as $x ) {
				$delayed[] = $x === $moved_from ? $moved_to : $x;
			}
			$d2 = Courses::run( $rule, $plan, $start, $delayed, $today, $fence, $join, $finish );
			// A broken run is projected from today (a new run could start today); a later last dose can
			// keep a run from breaking at all, so the two are compared only while neither is broken.
			if ( 'broken' !== $r['state'] && 'broken' !== $d2['state'] && $d2['shift'] < $r['shift'] ) {
				$note( 'a later dose made the shift smaller', $case, $moved_from . ' → ' . $moved_to . ': ' . $r['shift'] . ' → ' . $d2['shift'] );
			}
		}
	}
}

echo "Random histories: $cases\n";
ksort( $tally );
echo '  states seen: ' . json_encode( $tally ) . "\n";
check( 'every state is reached by the invented histories', 6 === count( $tally ), json_encode( $tally ) );
check( "Courses::run() agrees with the plain day-by-day walk on all $cases histories", $cases === $agree, ( $cases - $agree ) . ' differ' );
check( 'the rules hold for every history (gaps, restarts, one due day, finish after the last needed dose, duplicates, closer doses, one more day, a later dose)', ! $failures, implode( "\n       ", array_slice( $failures, 0, 12 ) ) . ( count( $failures ) > 12 ? "\n       … " . count( $failures ) . ' in all' : '' ) );

fh_finish();
