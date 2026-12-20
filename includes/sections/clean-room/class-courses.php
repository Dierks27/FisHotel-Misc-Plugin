<?php
/**
 * Clean Room medication runs — PURE (0.46.39). A "run" is a medication
 * that has to go in a number of times in a row, a set number of days
 * apart, for the treatment to work: Metronidazole five times, every other
 * day; the fluke treatment twice, six or seven days apart. On the schedule these
 * are ordinary dose steps on fixed days; here the doses that really went
 * in are walked, so a late dose moves the rest of the run (and the bath
 * after it) instead of leaving the schedule pointing at days that no
 * longer hold.
 *
 * The rules, as the owner gave them:
 * - Metronidazole: 2 days apart; 3 apart still holds (the doses after it
 *   move one day, it is a red alert, and one extra dose is offered at the
 *   end when it fits before the bath); 4 or more apart and the run is
 *   broken: that dose is dose 1 of a new run and 4 more follow. A full run
 *   is 5; his schedule lists 6 on purpose — the 6th is a planned extra.
 * - The fluke treatment (9.5 mg per gallon, the schedule's two "flukes"
 *   doses): 6 days apart, 7 still fine (no alert); later than that
 *   the late dose counts as a new first dose, and the second is due 6 to
 *   7 days after it. Two in a run, no extra offered.
 * - A dose closer than the gap does not count and does not break the run
 *   (shared water dosed for another group).
 *
 * The rules live in the option of Missed (OPTION 'rules'), never in the
 * medication row: a save on 0.46.38 would drop an unknown key there. An
 * absent key is the seed below; 'off' switches a run off; any other
 * medication has no run.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room;

defined( 'ABSPATH' ) || exit;

/**
 * Class Courses
 */
class Courses {

	/**
	 * The seeded rules: key => gap (days between doses), slack (the most
	 * days apart that still holds), run (doses in a full run), late_red (a
	 * dose later than the gap is a red alert), extra (after such a dose,
	 * one extra dose is offered at the end). 'fluke' stands for the
	 * medication the seed list doses at FLUKE_RATE (fluke_key()).
	 *
	 * @var array<string, array>
	 */
	const SEED_RULES = array(
		'metro' => array(
			'gap'      => 2,
			'slack'    => 3,
			'run'      => 5,
			'late_red' => true,
			'extra'    => true,
		),
		'fluke' => array(
			'gap'      => 6,
			'slack'    => 7,
			'run'      => 2,
			'late_red' => false,
			'extra'    => false,
		),
	);

	/**
	 * The owner's answer: an extra dose (the planned 6th metro, or one
	 * offered after a late dose) is optional — listed on its day, and when
	 * it is not given it lapses quietly: no alert, no answer needed. False
	 * would make a missed extra an alert like any other step.
	 *
	 * @var bool
	 */
	const EXTRAS_OPTIONAL = true;

	/**
	 * The owner's answer: new fish put into water that is already on a run
	 * medication count every dose given on or after their own QT start,
	 * even before their own planned first day (the water is never dosed
	 * twice inside a gap). False would make them wait for their own day.
	 *
	 * @var bool
	 */
	const SHARED_DOSES_COUNT = true;

	/**
	 * The fluke treatment's seeded rate (Protocol::DOSE_RATES, grams per
	 * gallon): how its key is found without naming it here.
	 *
	 * @var float
	 */
	const FLUKE_RATE = 0.0095;

	/**
	 * Most days of a plan looked at (Protocol::MAX_DAY).
	 *
	 * @var int
	 */
	const MAX_DAY = 120;

	/**
	 * The run rule of a medication, or null when it has none.
	 *
	 * @param string $key    Medication key (Protocol::medication_key()).
	 * @param array  $option The Missed option (its 'rules', when present).
	 * @return array|null { gap, slack, run, late_red, extra }
	 */
	public static function rule( $key, array $option = array() ) {
		$key   = (string) $key;
		$rules = isset( $option['rules'] ) && is_array( $option['rules'] ) ? $option['rules'] : array();
		$seed  = self::seed_rule( $key );
		if ( array_key_exists( $key, $rules ) ) {
			if ( ! is_array( $rules[ $key ] ) ) {
				return null; // 'off' (or anything that is not a rule): no run.
			}
			return self::normalize_rule( $rules[ $key ], $seed );
		}
		return $seed;
	}

	/**
	 * The seeded rule of a medication key, or null.
	 *
	 * @param string $key Medication key.
	 * @return array|null
	 */
	public static function seed_rule( $key ) {
		$key = (string) $key;
		if ( '' !== $key && $key === self::fluke_key() ) {
			return self::SEED_RULES['fluke'];
		}
		return 'fluke' !== $key && isset( self::SEED_RULES[ $key ] ) ? self::SEED_RULES[ $key ] : null;
	}

	/**
	 * The key of the fluke treatment in the seed list (its rate), '' when
	 * the seed has none.
	 *
	 * @return string
	 */
	public static function fluke_key() {
		foreach ( Protocol::DOSE_RATES as $key => $rate ) {
			if ( abs( (float) $rate - self::FLUKE_RATE ) < 0.00001 ) {
				return (string) $key;
			}
		}
		return '';
	}

	/**
	 * The medication keys with a seeded run (metro and the fluke treatment).
	 *
	 * @return string[]
	 */
	public static function seeded_keys() {
		$out = array();
		foreach ( array_keys( self::SEED_RULES ) as $key ) {
			$out[] = 'fluke' === $key ? self::fluke_key() : (string) $key;
		}
		return array_values( array_filter( $out, 'strlen' ) );
	}

	/**
	 * A stored rule made whole and sane: gap 1–60, slack gap–gap+30, run
	 * 1–30 (no run below 1 → null), the two ticks as booleans.
	 *
	 * @param array      $raw  Stored rule.
	 * @param array|null $seed The seed it falls back to, key by key.
	 * @return array|null
	 */
	public static function normalize_rule( array $raw, $seed = null ) {
		$base = is_array( $seed ) ? $seed : array(
			'gap'      => 2,
			'slack'    => 2,
			'run'      => 0,
			'late_red' => true,
			'extra'    => false,
		);
		$gap  = isset( $raw['gap'] ) && is_numeric( $raw['gap'] ) ? (int) $raw['gap'] : (int) $base['gap'];
		$gap  = max( 1, min( 60, $gap ) );
		$slack = isset( $raw['slack'] ) && is_numeric( $raw['slack'] ) ? (int) $raw['slack'] : max( $gap, (int) $base['slack'] );
		$slack = max( $gap, min( $gap + 30, $slack ) );
		$run   = isset( $raw['run'] ) && is_numeric( $raw['run'] ) ? (int) $raw['run'] : (int) $base['run'];
		if ( $run < 1 ) {
			return null;
		}
		return array(
			'gap'      => $gap,
			'slack'    => $slack,
			'run'      => min( 30, $run ),
			'late_red' => array_key_exists( 'late_red', $raw ) ? (bool) $raw['late_red'] : (bool) $base['late_red'],
			'extra'    => array_key_exists( 'extra', $raw ) ? (bool) $raw['extra'] : (bool) $base['extra'],
		);
	}

	/**
	 * Whether a step is a plain dose of ONE medication (no combo).
	 *
	 * @param array  $step Step.
	 * @param string $key  Medication key.
	 * @return bool
	 */
	public static function names_only( array $step, $key ) {
		if ( 'dose' !== (string) ( $step['kind'] ?? '' ) ) {
			return false;
		}
		$label = (string) ( $step['label'] ?? '' );
		if ( Todo::combo( $label ) ) {
			return false;
		}
		return (string) $key === (string) Protocol::medication_key( $label );
	}

	/**
	 * The plan of one medication on a schedule: the days its plain dose
	 * steps fall on (in an area), the label of each, how many make a run
	 * and how many after that are planned extras, and whether the
	 * schedule's own spacing fits the rule — a schedule whose doses are
	 * closer or further apart than the rule allows is not a run there and
	 * its steps stay day by day (14 Day CF's fluke doses, 5 and 2 days
	 * apart). Null when the schedule doses it on no day.
	 *
	 * @param array[] $steps The template.
	 * @param string  $key   Medication key.
	 * @param string  $area  spa|clean|'' (Protocol::applies()).
	 * @param array   $rule  rule().
	 * @return array|null { key, days[], labels[], needed, planned_extras, fits }
	 */
	public static function plan( array $steps, $key, $area, array $rule ) {
		$by_day = array();
		foreach ( $steps as $step ) {
			if ( ! self::names_only( $step, $key ) || ! Protocol::applies( $step, (string) $area ) ) {
				continue;
			}
			for ( $day = 1; $day <= self::MAX_DAY; $day++ ) {
				if ( Protocol::is_due( $step, $day ) && ! isset( $by_day[ $day ] ) ) {
					$by_day[ $day ] = (string) $step['label'];
				}
			}
		}
		if ( ! $by_day ) {
			return null;
		}
		ksort( $by_day );
		$days   = array_keys( $by_day );
		$fits   = true;
		$gap    = (int) $rule['gap'];
		$slack  = (int) $rule['slack'];
		$count  = count( $days );
		for ( $i = 1; $i < $count; $i++ ) {
			// A run is read only on a schedule that keeps the rule's own rhythm: days farther apart (even within
			// "still holds up to") would be asked at the rule's gap with nothing missed — another To do than the
			// schedule's. Such a schedule is asked day by day, as before 0.46.39.
			$apart = $days[ $i ] - $days[ $i - 1 ];
			if ( $apart !== $gap ) {
				$fits = false;
			}
		}
		$needed = min( (int) $rule['run'], $count );
		return array(
			'key'            => (string) $key,
			'days'           => $days,
			'labels'         => array_values( $by_day ),
			'needed'         => $needed,
			'planned_extras' => $count - $needed,
			'fits'           => $fits,
		);
	}

	/**
	 * Days from one date to another (b − a; both Y-m-d).
	 *
	 * @param string $a Y-m-d.
	 * @param string $b Y-m-d.
	 * @return int
	 */
	public static function apart( $a, $b ) {
		$n = Replay::day_number( (string) $a, (string) $b );
		return null === $n ? 0 : $n - 1;
	}

	/**
	 * Walk one group's run of one medication through the doses that count
	 * for it, and say where it stands today.
	 *
	 * The walk: the first dose is the first date on or after the start
	 * (its due day is $join when the water is already running the
	 * medication for another group, else the plan's first day). After the
	 * last counted dose L, a dose closer than the gap is ignored; one gap
	 * to slack days later is counted (later than the gap = a late dose);
	 * later than slack, the run is broken and that dose starts a new run.
	 *
	 * Real doses are the truth of a run. Only a plan dose whose whole
	 * window closed before the ASSUMPTION line ($assume: the install day,
	 * when no dose of it is logged before that day — Missed::assume_line();
	 * never a schedule change, the day a group was typed in, "Count missed
	 * steps from today" or what only decides what is listed) and that has
	 * no real dose is taken as given, on its due
	 * day — and not even then when a real dose lies closer to that day
	 * than the gap: that real dose IS the dose, given early or late. So a
	 * run really broken after the line stays broken, and a late first dose
	 * is never "too close" to an assumed one.
	 *
	 * The first dose of water the group came into ($arrive: on the day it
	 * came, or the first one after) that is closer than the gap to its
	 * last counted dose takes that dose's place (the group now runs on the
	 * new water's days; it is not a dose more) when its next dose then
	 * still falls within the slack of that real dose (no more than slack −
	 * gap days after it: Metronidazole and the fluke treatment, the next
	 * day): the water is never dosed two days running because a group came
	 * in, and no group waits past its rule for another water's rhythm.
	 *
	 * The run is done at the needed-th dose of the run it is in.
	 *
	 * @param array    $rule   rule().
	 * @param array    $plan   plan().
	 * @param string   $start  The group's QT start (day 1), Y-m-d.
	 * @param string[] $doses  Site dates of the doses that count for this group (any order, duplicates allowed).
	 * @param string   $today  Site date.
	 * @param string   $assume The assumption line ('' = none).
	 * @param string   $join   The water's next dose day when it runs the medication for another group ('' = none).
	 * @param string   $finish The (moved) finish day: extras are listed only before it ('' = all listed).
	 * @param string[] $arrive Days of $doses that were the first of a water the group came into.
	 * @return array {
	 *   state: waiting|upcoming|due|last_day|broken|done, n, needed, run_no, last, next_due, last_ok,
	 *   counted[] {date, how: logged|assumed, late, run, was?}, late[], breaks[] {after, due, by},
	 *   planned_last, projected_last, shift, extras[] {date, kind: planned|offered, given}, join (as given)
	 * }
	 */
	public static function run( array $rule, array $plan, $start, array $doses, $today, $assume = '', $join = '', $finish = '', array $arrive = array() ) {
		$gap    = max( 1, (int) $rule['gap'] );
		$slack  = max( $gap, (int) $rule['slack'] );
		$needed = max( 1, (int) ( $plan['needed'] ?? $rule['run'] ) );
		$days   = array_values( array_map( 'intval', (array) ( $plan['days'] ?? array() ) ) );
		$start  = (string) $start;
		$today  = (string) $today;
		$assume = Replay::is_date( $assume ) ? (string) $assume : '';
		$arrive = array_flip( array_map( 'strval', $arrive ) );

		$first_planned = Replay::add_days( $start, ( $days ? $days[0] : 1 ) - 1 );
		$planned_last  = Replay::add_days( $start, ( isset( $days[ $needed - 1 ] ) ? $days[ $needed - 1 ] : ( $days ? end( $days ) : 1 ) ) - 1 );

		// The doses that count: on or after the start, not after today, each day once, in order.
		$list = array();
		foreach ( $doses as $date ) {
			$date = (string) $date;
			if ( Replay::is_date( $date ) && strcmp( $date, $start ) >= 0 && strcmp( $date, $today ) <= 0 ) {
				$list[ $date ] = true;
			}
		}
		ksort( $list );
		$list = array_keys( $list );

		$counted  = array();
		$late     = array();
		$breaks   = array();
		$run_no   = 1;
		$in_run   = 0;   // Doses counted in the run it is in.
		$run_late = 0;   // Late doses in the run it is in (one offered extra each).
		$last     = '';
		$next_due = Replay::is_date( $join ) ? (string) $join : $first_planned;
		$last_ok  = Replay::add_days( $next_due, $slack - $gap );
		$i        = 0;
		$total    = count( $list );

		while ( $in_run < $needed ) {
			$d = $i < $total ? $list[ $i ] : '';
			// A window that closed before the assumption line with no dose in it: assumed given on its due
			// day — unless a real dose lies closer to that day than the gap (the real one is that dose).
			if ( '' !== $assume && strcmp( $last_ok, $assume ) < 0 && ( '' === $d || strcmp( $d, $last_ok ) > 0 ) && ( '' === $d || self::apart( $next_due, $d ) >= $gap ) ) {
				$counted[] = array(
					'date' => $next_due,
					'how'  => 'assumed',
					'late' => false,
					'run'  => $run_no,
				);
				$last = $next_due;
				$in_run++;
				$next_due = Replay::add_days( $last, $gap );
				$last_ok  = Replay::add_days( $last, $slack );
				continue;
			}
			if ( '' === $d ) {
				break;
			}
			$i++;
			if ( '' !== $last && self::apart( $last, $d ) < $gap ) {
				if ( isset( $arrive[ $d ] ) && self::apart( $last, $d ) <= $slack - $gap && $counted && 'logged' === $counted[ count( $counted ) - 1 ]['how'] ) {
					// The first dose of water it came into: it takes the place of its last (one dose, the new
					// water's day), so the run goes on with that water's rhythm.
					$at                     = count( $counted ) - 1;
					$counted[ $at ]['was']  = $counted[ $at ]['was'] ?? $counted[ $at ]['date'];
					$counted[ $at ]['date'] = $d;
					$last                   = $d;
					$next_due               = Replay::add_days( $last, $gap );
					$last_ok                = Replay::add_days( $last, $slack );
				}
				continue; // Closer than the gap: shared water dosed for someone else. Not counted, nothing broken.
			}
			if ( strcmp( $d, $last_ok ) <= 0 ) {
				$is_late = '' !== $last && self::apart( $last, $d ) > $gap;
				if ( $is_late ) {
					$late[] = $d;
					$run_late++;
				}
				$counted[] = array(
					'date' => $d,
					'how'  => 'logged',
					'late' => $is_late,
					'run'  => $run_no,
				);
				$in_run++;
			} else {
				// Past the slack: the run is broken (or, before any dose, it simply starts late).
				if ( '' !== $last ) {
					$breaks[] = array(
						'after' => $last,
						'due'   => $next_due,
						'by'    => $d,
					);
					$run_no++;
				}
				$in_run    = 1;
				$run_late  = 0;
				$counted[] = array(
					'date' => $d,
					'how'  => 'logged',
					'late' => false,
					'run'  => $run_no,
				);
			}
			$last     = $d;
			$next_due = Replay::add_days( $last, $gap );
			$last_ok  = Replay::add_days( $last, $slack );
		}

		$done = $in_run >= $needed;
		if ( $done ) {
			$state     = 'done';
			$n         = $needed;
			$projected = $last;
			$next_due  = '';
			$last_ok   = '';
		} elseif ( strcmp( $start, $today ) > 0 ) {
			$state     = 'waiting';
			$n         = 1;
			$projected = $planned_last;
		} else {
			$n = $in_run + 1;
			if ( strcmp( $next_due, $today ) > 0 ) {
				$state = 'upcoming';
			} elseif ( $next_due === $today ) {
				$state = 'due';
			} elseif ( strcmp( $today, $last_ok ) <= 0 ) {
				$state = 'last_day';
			} else {
				$state = 'broken';
			}
			if ( 'broken' === $state ) {
				// The next dose starts a new run: it and needed − 1 more.
				$n         = 1;
				$projected = Replay::add_days( $today, ( $needed - 1 ) * $gap );
			} else {
				$from      = strcmp( $next_due, $today ) > 0 ? $next_due : $today;
				$projected = Replay::add_days( $from, ( $needed - $n ) * $gap );
			}
		}

		$shift = max( 0, self::apart( $planned_last, $projected ) );

		// Extras after the run: the planned ones (a schedule listing more than a run), then one per late
		// dose of the run that completed (when the rule offers them). Never part of the run; they never
		// move the finish, and they are listed only before it.
		$planned_extras = max( 0, (int) ( $plan['planned_extras'] ?? 0 ) );
		$offered        = ! empty( $rule['extra'] ) ? $run_late : 0;
		$extras         = array();
		$cur            = $projected;
		for ( $k = 0; $k < $planned_extras + $offered; $k++ ) {
			$given = '';
			$near  = '';
			if ( $done ) {
				// A real dose after the run, gap to slack days after the one before it, is this extra given.
				// With none, one closer than the gap (the water dosed for another group) puts the extra on the
				// water's days: an extra is never asked the day after the water was dosed.
				while ( $i < $total ) {
					$d = $list[ $i ];
					if ( self::apart( $cur, $d ) < $gap ) {
						if ( strcmp( $d, $cur ) > 0 ) {
							$near = $d;
						}
						$i++;
						continue;
					}
					if ( self::apart( $cur, $d ) <= $slack ) {
						$given = $d;
						$i++;
					}
					break;
				}
			}
			$date     = '' !== $given ? $given : Replay::add_days( '' !== $near ? $near : $cur, $gap );
			$cur      = $date;
			$extras[] = array(
				'date'  => $date,
				'kind'  => $k < $planned_extras ? 'planned' : 'offered',
				'given' => '' !== $given,
			);
		}
		if ( Replay::is_date( $finish ) ) {
			$extras = array_values(
				array_filter(
					$extras,
					static function ( $extra ) use ( $finish ) {
						return strcmp( (string) $extra['date'], (string) $finish ) < 0;
					}
				)
			);
		}

		return array(
			'state'          => $state,
			'n'              => $n,
			'needed'         => $needed,
			'run_no'         => $run_no,
			'last'           => $last,
			'next_due'       => $next_due,
			'last_ok'        => $last_ok,
			'counted'        => $counted,
			'late'           => $late,
			'breaks'         => $breaks,
			'first_planned'  => $first_planned,
			'planned_last'   => $planned_last,
			'projected_last' => $projected,
			'shift'          => $shift,
			'extras'         => $extras,
			'join'           => Replay::is_date( $join ) ? (string) $join : '',
		);
	}
}
