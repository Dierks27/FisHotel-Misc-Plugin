<?php
/**
 * Clean Room missed steps (0.46.39). Everything here is worked out fresh,
 * on every request, from what is already stored — the tank log, the
 * groups' events, the schedules and today's date —; nothing is cached and
 * there is no table of its own.
 *
 * This file holds the pure parts: where a group stood on each day (its
 * water timeline), the hidden marker an answer note carries, the option
 * with the fences (the first day judged), the copper start, the past-day
 * judging and the room-wide result every screen reads (room()).
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room;

defined( 'ABSPATH' ) || exit;

/**
 * Class Missed
 */
class Missed {

	/**
	 * The option: { since, reset, rules, finish_follows, plans, bodies }
	 * (autoload). since = the first day judged, written ONCE at the first
	 * boot of 0.46.39 (add_option()); reset = "Count missed steps from
	 * today"; rules = the run rules (Courses::rule()); finish_follows = the
	 * bath and the move wait for late runs; plans + bodies = the plan log:
	 * the schedule each water had on each day (with_plans(), plan_at()),
	 * pruned to what an open group can still reach.
	 *
	 * @var string
	 */
	const OPTION = 'fishotel_cleanroom_missed';

	/**
	 * A missed step older than this many days is not shown.
	 *
	 * @var int
	 */
	const LOOK_BACK = 30;

	/**
	 * The tank log is read from the earliest QT start of a group in
	 * quarantine water (every dose a run needs, however long ago), but
	 * never more than this many days back (Store::missed_read_from()).
	 *
	 * @var int
	 */
	const READ_FLOOR = 400;

	/**
	 * Answers stay listed (grey, "Answered lately") this many days.
	 *
	 * @var int
	 */
	const ANSWERED_DAYS = 7;

	/**
	 * What starts the hidden part of an answer note (like the import
	 * marker: a sentence first, then this, then the fields joined by |).
	 *
	 * @var string
	 */
	const MARK = ' · missed:';

	/**
	 * The answers a marker may carry: not done (skip), done late (late), no
	 * extra dose (noextra), the water already had copper (hadcu), the QT
	 * started by an answer — today, on a day, or its copper logged late
	 * (started) —, and an answer taken back (off).
	 *
	 * @var string[]
	 */
	const VERBS = array( 'skip', 'late', 'noextra', 'hadcu', 'started', 'off' );

	/**
	 * The subject of the copper-start item in a marker.
	 *
	 * @var string
	 */
	const COPPER_START = 'copper start';

	/**
	 * At most this many plan log entries of one water for one day (with_plans()).
	 *
	 * @var int
	 */
	const DAY_ENTRIES = 4;

	/* ============================================================== */
	/*  The option and the fences                                      */
	/* ============================================================== */

	/**
	 * The option in its shape, from whatever is stored (pure).
	 *
	 * @param mixed $raw Stored value.
	 * @return array{since: string, reset: string, rules: array, finish_follows: bool, plans: array, bodies: array}
	 */
	public static function normalize_option( $raw ) {
		$raw   = is_array( $raw ) ? $raw : array();
		$rules = array();
		foreach ( (array) ( $raw['rules'] ?? array() ) as $key => $rule ) {
			if ( 'off' === $rule ) {
				$rules[ (string) $key ] = 'off';
			} elseif ( is_array( $rule ) ) {
				$rules[ (string) $key ] = $rule;
			}
		}
		list( $plans, $bodies ) = self::normalize_plans( $raw['plans'] ?? null, $raw['bodies'] ?? null );
		return array(
			'since'          => isset( $raw['since'] ) && Replay::is_date( $raw['since'] ) ? (string) $raw['since'] : '',
			'reset'          => isset( $raw['reset'] ) && Replay::is_date( $raw['reset'] ) ? (string) $raw['reset'] : '',
			'rules'          => $rules,
			'finish_follows' => ! array_key_exists( 'finish_follows', $raw ) || ! empty( $raw['finish_follows'] ),
			'plans'          => $plans,
			'bodies'         => $bodies,
		);
	}

	/**
	 * The stored option, in its shape.
	 *
	 * @return array normalize_option().
	 */
	public static function option() {
		return self::normalize_option( function_exists( 'get_option' ) ? get_option( self::OPTION, null ) : null );
	}

	/**
	 * Write the first day judged, once: on the first boot of 0.46.39 the
	 * option does not exist and gets since = today. A site that ran 0.46.39
	 * before keeps its day (a rollback and forward again judges the days in
	 * between; "Count missed steps from today" clears them).
	 *
	 * @param string $today Site date.
	 * @return array normalize_option().
	 */
	public static function ensure_since( $today ) {
		if ( ! function_exists( 'get_option' ) || ! Replay::is_date( $today ) ) {
			return self::normalize_option( null );
		}
		$stored = get_option( self::OPTION, null );
		if ( is_array( $stored ) && Replay::is_date( $stored['since'] ?? null ) ) {
			return self::normalize_option( $stored );
		}
		$option          = self::normalize_option( $stored );
		$option['since'] = (string) $today;
		if ( null === $stored || false === $stored ) {
			add_option( self::OPTION, $option, '', 'yes' );
		} else {
			update_option( self::OPTION, $option, true );
		}
		return $option;
	}

	/**
	 * The first day judged (pure): the later of the day 0.46.39 first ran
	 * and "Count missed steps from today". '' = none. A schedule change is
	 * never a fence: the days before it keep the schedule they had (the
	 * plan log).
	 *
	 * @param array $option normalize_option().
	 * @return string
	 */
	public static function fence( array $option ) {
		return self::latest( array( (string) ( $option['since'] ?? '' ), (string) ( $option['reset'] ?? '' ) ) );
	}

	/* ============================================================== */
	/*  The plan log: the schedule each water had on each day          */
	/* ============================================================== */

	/**
	 * The plan log in its shape, from whatever is stored (pure): plans
	 * (water => { label, type, log: [ [ day, signature ], … ] }, day '' =
	 * since ever) and bodies (signature => body). Anything else is left out.
	 *
	 * @param mixed $plans  Stored plans.
	 * @param mixed $bodies Stored bodies.
	 * @return array{0: array, 1: array}
	 */
	private static function normalize_plans( $plans, $bodies ) {
		$out_bodies = array();
		foreach ( is_array( $bodies ) ? $bodies : array() as $sig => $body ) {
			if ( is_array( $body ) && isset( $body['steps'] ) && is_array( $body['steps'] ) && '' !== (string) $sig ) {
				$out_bodies[ (string) $sig ] = array(
					'steps'      => array_values( array_filter( $body['steps'], 'is_array' ) ),
					'area'       => (string) ( $body['area'] ?? '' ),
					'quarantine' => ! empty( $body['quarantine'] ),
					'start'      => Replay::is_date( $body['start'] ?? null ) ? (string) $body['start'] : '',
					'runs'       => is_array( $body['runs'] ?? null ) ? array_filter( $body['runs'], 'is_array' ) : array(),
				) + ( array_key_exists( 'follows', $body ) ? array( 'follows' => ! empty( $body['follows'] ) ) : array() );
			}
		}
		$out_plans = array();
		foreach ( is_array( $plans ) ? $plans : array() as $water => $plan ) {
			if ( ! is_array( $plan ) || '' === (string) $water ) {
				continue;
			}
			$log = array();
			foreach ( (array) ( $plan['log'] ?? array() ) as $entry ) {
				if ( is_array( $entry ) && 2 === count( $entry ) && ( '' === (string) $entry[0] || Replay::is_date( (string) $entry[0] ) ) && isset( $out_bodies[ (string) $entry[1] ] ) ) {
					$log[] = array( (string) $entry[0], (string) $entry[1] );
				}
			}
			if ( $log ) {
				$out_plans[ (string) $water ] = array(
					'label' => (string) ( $plan['label'] ?? '' ),
					'type'  => 'temp' === (string) ( $plan['type'] ?? '' ) ? 'temp' : 'system',
					'log'   => $log,
				);
			}
		}
		return array( $out_plans, $out_bodies );
	}

	/**
	 * What a water's schedule is, for judging (pure): its steps (as the
	 * checks read them: no notes), area, whether it is quarantine water,
	 * a temporary tank's own day 1, and the run rules of the medications
	 * whose plan fits it. The signature covers only what is judged: the
	 * steps' kinds, days, repeats, areas and the label they are matched by
	 * (case and spacing aside, in any order), the rule for a day when it has
	 * one (0.46.41), the area, the day 1, the
	 * rules, and the tick "the bath day follows the runs" (so turning it
	 * on or off is a change like any other: the days before keep the tick
	 * they had, a group that finished stays finished). A rename, a Save
	 * with nothing changed, a note: the same.
	 *
	 * @param array $water  A water of room() (steps, area, quarantine, start, type).
	 * @param array $option normalize_option() (rules, finish_follows).
	 * @return array{sig: string, body: array}
	 */
	public static function plan_body( array $water, array $option ) {
		$steps = array();
		foreach ( (array) ( $water['steps'] ?? array() ) as $step ) {
			if ( ! is_array( $step ) ) {
				continue;
			}
			$one     = array(
				'label' => (string) ( $step['label'] ?? '' ),
				'kind'  => (string) ( $step['kind'] ?? '' ),
				'day'   => (int) ( $step['day'] ?? 1 ),
				'every' => (int) ( $step['every'] ?? 0 ),
				'until' => isset( $step['until'] ) && null !== $step['until'] ? (int) $step['until'] : null,
				'where' => (string) ( $step['where'] ?? 'any' ),
			) + ( isset( $step['rule'] ) ? array( 'rule' => (array) $step['rule'] ) : array() ); // Its day by a rule (0.46.41): kept as the rule, read per group (body_on()).
			$steps[] = $one;
		}
		$body = array(
			'steps'      => $steps,
			'area'       => (string) ( $water['area'] ?? '' ),
			'quarantine' => ! empty( $water['quarantine'] ),
			'start'      => 'temp' === (string) ( $water['type'] ?? '' ) && Replay::is_date( $water['start'] ?? null ) ? (string) $water['start'] : '',
			'runs'       => array(),
			'follows'    => ! empty( $option['finish_follows'] ), // "The bath day follows the runs" as it was (P3).
		);
		// (With a rule for a step's day: every run it has for a QT start on some weekday; a group's own is read from it.)
		foreach ( Protocol::has_rules( $steps ) ? Protocol::week_starts() : array( '' ) as $start ) {
			foreach ( self::runs_of( array( 'steps' => Protocol::resolve( $steps, $start ), 'area' => $body['area'] ), $option ) as $med => $run ) {
				$body['runs'][ $med ] = $run['rule'];
			}
		}
		ksort( $body['runs'] );
		return array(
			'sig'  => self::body_sig( $body ),
			'body' => $body,
		);
	}

	/**
	 * The signature of a plan body (pure): what is judged of it, see
	 * plan_body().
	 *
	 * @param array $body steps, area, quarantine, start, runs, follows.
	 * @return string
	 */
	private static function body_sig( array $body ) {
		$parts = array();
		foreach ( (array) $body['steps'] as $one ) {
			$part = array( $one['kind'], $one['day'], $one['every'], (string) $one['until'], $one['where'], Protocol::tick_key( $one['label'] ) );
			if ( isset( $one['rule'] ) ) {
				$part[] = md5( serialize( $one['rule'] ) );
			}
			$parts[] = implode( '|', $part );
		}
		sort( $parts );
		return substr( md5( serialize( array( $parts, $body['area'], $body['quarantine'], $body['start'], $body['runs'], $body['follows'] ?? null ) ) ), 0, 12 );
	}

	/**
	 * A plan body as one group reads it (pure, 0.46.41): the steps whose day
	 * is a rule on the days they fall on for its QT start (Protocol::
	 * resolve()), and the runs those days keep. A body without a rule is
	 * itself. A temporary tank's counts from the tank's own day 1.
	 *
	 * @param array  $body  A plan body.
	 * @param string $start The group's day 1.
	 * @return array
	 */
	private static function body_on( array $body, $start ) {
		if ( ! Protocol::has_rules( (array) $body['steps'] ) ) {
			return $body;
		}
		$body['steps'] = Protocol::resolve( (array) $body['steps'], Replay::is_date( $body['start'] ?? null ) ? (string) $body['start'] : (string) $start );
		foreach ( (array) ( $body['runs'] ?? array() ) as $med => $rule ) {
			$plan = Courses::plan( $body['steps'], (string) $med, (string) $body['area'], $rule );
			if ( null === $plan || ! $plan['fits'] ) {
				unset( $body['runs'][ $med ] );
			}
		}
		return $body;
	}

	/**
	 * The option with its plan log as one group reads it (pure, 0.46.41):
	 * every schedule on the days it has for the group's QT start, signed by
	 * those days. Two schedules that come to the same days are the same
	 * schedule for it, so a change from "day 8" to "the first Wednesday
	 * after QT start" is no change at all for a group whose QT started on a
	 * Wednesday: no stint, no moved day, no line. Without a rule in the log
	 * the option comes back as it is.
	 *
	 * @param array  $option normalize_option() (plans, bodies).
	 * @param string $start  The group's day 1.
	 * @return array
	 */
	private static function option_on( array $option, $start ) {
		static $memo = array();
		$ruled = false;
		foreach ( (array) ( $option['bodies'] ?? array() ) as $body ) {
			$ruled = $ruled || Protocol::has_rules( (array) $body['steps'] );
		}
		if ( ! $ruled || ! Replay::is_date( $start ) ) {
			return $option;
		}
		$k = Protocol::weekday_of( $start ) . md5( serialize( array( $option['plans'] ?? array(), $option['bodies'] ) ) );
		if ( ! isset( $memo[ $k ] ) ) {
			$sigs   = array();
			$bodies = array();
			foreach ( $option['bodies'] as $sig => $body ) {
				$mine                   = self::body_on( $body, $start );
				$sigs[ (string) $sig ]  = $mine === $body ? (string) $sig : self::body_sig( $mine );
				$bodies[ $sigs[ (string) $sig ] ] = $bodies[ $sigs[ (string) $sig ] ] ?? $mine;
			}
			$plans = array();
			foreach ( (array) ( $option['plans'] ?? array() ) as $water => $plan ) {
				// The log as with_plans() would have written it, had every schedule been these days from the start.
				$log = array();
				foreach ( $plan['log'] as $at => $entry ) {
					if ( isset( $plan['log'][ $at + 1 ] ) && $plan['log'][ $at + 1 ][0] === $entry[0] ) {
						continue; // Not the day's last one: below, with it.
					}
					$sig = $sigs[ (string) $entry[1] ];
					$day = array();
					foreach ( $plan['log'] as $one ) {
						if ( $one[0] === $entry[0] && $sigs[ (string) $one[1] ] !== $sig ) {
							$day[ $sigs[ (string) $one[1] ] ] = array( $one[0], $sigs[ (string) $one[1] ] );
						}
					}
					if ( $day || ! $log || $log[ count( $log ) - 1 ][1] !== $sig ) {
						$log   = array_merge( $log, array_values( $day ) );
						$log[] = array( $entry[0], $sig );
					}
				}
				$plans[ $water ] = array_merge( $plan, array( 'log' => $log ) );
			}
			$memo       = count( $memo ) > 60 ? array() : $memo;
			$memo[ $k ] = array( $plans, $bodies );
		}
		$option['plans']  = $memo[ $k ][0];
		$option['bodies'] = $memo[ $k ][1];
		return $option;
	}

	/**
	 * A water, every water and the plan log as one group reads them (pure,
	 * 0.46.41): the schedule on the days it has for that group's QT start.
	 * With no rule in any schedule this is what every group shares.
	 *
	 * @param array  $water  The water it stands in.
	 * @param array  $waters Every water.
	 * @param array  $option normalize_option() (with the plan log).
	 * @param string $start  The group's day 1.
	 * @return array{option: array, waters: array, sig: string, steps: array[], move: int, end: int, runs: array}
	 */
	private static function read_for( array $water, array $waters, array $option, $start ) {
		foreach ( $waters as $key => $one ) {
			$waters[ $key ] = self::water_steps_on( $one, $option, $start );
		}
		$water = self::water_steps_on( $water, $option, $start );
		return array(
			'option' => self::option_on( $option, $start ),
			'waters' => $waters,
			'sig'    => (string) ( $water['sig'] ?? '' ),
			'steps'  => (array) $water['steps'],
			'move'   => Line_Dates::move_day( (array) $water['steps'] ),
			'end'    => self::end_day( (array) $water['steps'] ),
			'runs'   => self::runs_of( $water, $option ),
		);
	}

	/**
	 * A water of room() with its schedule on one group's days (pure): read_for().
	 *
	 * @param array  $water  Water.
	 * @param array  $option normalize_option().
	 * @param string $start  The group's day 1 (a temporary tank's own counts there).
	 * @return array
	 */
	private static function water_steps_on( array $water, array $option, $start ) {
		if ( ! Protocol::has_rules( (array) $water['steps'] ) ) {
			return $water;
		}
		$water['steps'] = Protocol::resolve( (array) $water['steps'], Replay::is_date( $water['start'] ?? null ) ? (string) $water['start'] : (string) $start );
		$water['sig']   = self::plan_body( $water, $option )['sig'];
		return $water;
	}

	/**
	 * The plan log with the schedules as they are now (pure). A water seen
	 * for the first time is logged "since ever" (day ''); one whose
	 * signature differs from its last entry gets an entry dated today — the
	 * day of the change belongs to the new schedule. The day's last entry is
	 * the day's schedule (plan_at()); the day's other schedules stay before
	 * it (up to DAY_ENTRIES in all, each once) as what that day's To do may
	 * have been drawn on — also when the day ends on the schedule it began
	 * with: such a day is no change (stints(): no stint, no finish, no run
	 * moves, I6), only its one-day facts are the steps every schedule of
	 * the day asked (step_lines()). A day earlier than the last
	 * entry (a screen reading the past) writes nothing. Entries no open
	 * group can reach any more ($floor: the earliest day read) are pruned,
	 * the last one on or before it kept; waters $keep does not name with no
	 * entry after it, and bodies no entry names, go.
	 *
	 * @param array    $option normalize_option().
	 * @param array    $now    water => { label, type, sig, body } (plan_body() of each water now).
	 * @param string   $today  Site date.
	 * @param string   $floor  The earliest day any open group can reach ('' = keep all).
	 * @param string[] $keep   Waters still named by an open group's timeline.
	 * @return array The option (plans, bodies).
	 */
	public static function with_plans( array $option, array $now, $today, $floor = '', array $keep = array() ) {
		$plans  = (array) ( $option['plans'] ?? array() );
		$bodies = (array) ( $option['bodies'] ?? array() );
		foreach ( $now as $water => $info ) {
			$sig            = (string) $info['sig'];
			$bodies[ $sig ] = $bodies[ $sig ] ?? $info['body'];
			$log            = (array) ( $plans[ $water ]['log'] ?? array() );
			$last           = $log ? $log[ count( $log ) - 1 ] : null;
			if ( null === $last ) {
				$log = array( array( '', $sig ) );
			} elseif ( $last[1] !== $sig && Replay::is_date( $today ) && ( '' === $last[0] || strcmp( (string) $today, $last[0] ) >= 0 ) ) {
				// The day's last entry is the day's schedule; the day's earlier ones stay as what that day's To do may
				// have been drawn on (step_lines(), run_shown(): its one-day facts only — never a finish, D6).
				$day = array();
				while ( $log && (string) $today === $log[ count( $log ) - 1 ][0] ) {
					array_unshift( $day, array_pop( $log ) );
				}
				$before = $log ? $log[ count( $log ) - 1 ] : null;
				// Every other schedule the day had stays: the day's To do may have been drawn on any of them (ROUND-5
				// S6.5, step_lines()) — also when the day ends on the schedule it began with (stints() then reads the
				// day as unchanged: nothing about its finish or its runs moves, I6).
				$day = array_values(
					array_filter(
						$day,
						static function ( $entry ) use ( $sig ) {
							return $entry[1] !== $sig;
						}
					)
				);
				if ( $day || null === $before || $before[1] !== $sig ) {
					$day   = array_slice( $day, -( self::DAY_ENTRIES - 1 ) );
					$day[] = array( (string) $today, $sig );
					foreach ( $day as $entry ) {
						$log[] = $entry;
					}
				}
				if ( ! $log ) {
					$log = array( array( '', $sig ) );
				}
			}
			$plans[ $water ] = array(
				'label' => (string) $info['label'],
				'type'  => (string) $info['type'],
				'log'   => $log,
			);
		}
		if ( Replay::is_date( $floor ) ) {
			foreach ( $plans as $water => $plan ) {
				$log  = $plan['log'];
				$from = 0;
				foreach ( $log as $at => $entry ) {
					if ( '' === $entry[0] || strcmp( $entry[0], (string) $floor ) <= 0 ) {
						$from = $at;
					}
				}
				$log = array_values( array_slice( $log, $from ) );
				if ( ! isset( $now[ $water ] ) && ! in_array( (string) $water, $keep, true ) ) {
					unset( $plans[ $water ] ); // A water gone (a tank taken down) that no open group stood in.
					continue;
				}
				$plans[ $water ]['log'] = $log;
			}
			$used = array();
			foreach ( $plans as $plan ) {
				foreach ( $plan['log'] as $entry ) {
					$used[ $entry[1] ] = true;
				}
			}
			$bodies = array_intersect_key( $bodies, $used );
		}
		ksort( $plans );
		$option['plans']  = $plans;
		$option['bodies'] = $bodies;
		return $option;
	}

	/**
	 * The schedule a water had on a day (pure): the body of the last entry
	 * of its log on or before that day — the first entry for any earlier
	 * day. Null for a water the log does not know.
	 *
	 * @param array  $option normalize_option() (plans, bodies).
	 * @param string $water  Water key.
	 * @param string $day    Y-m-d.
	 * @return array|null body + sig.
	 */
	public static function plan_at( array $option, $water, $day ) {
		$log = (array) ( $option['plans'][ (string) $water ]['log'] ?? array() );
		if ( ! $log ) {
			return null;
		}
		$sig = (string) $log[0][1];
		foreach ( $log as $entry ) {
			if ( '' === $entry[0] || strcmp( $entry[0], (string) $day ) <= 0 ) {
				$sig = (string) $entry[1];
			}
		}
		$body = $option['bodies'][ $sig ] ?? null;
		return is_array( $body ) ? $body + array( 'sig' => $sig ) : null;
	}

	/**
	 * The schedules a water had on a day before its last one (pure): the
	 * plan log's entries of that day but the last, each once.
	 *
	 * @param array  $option normalize_option() (plans).
	 * @param string $water  Water key.
	 * @param string $day    Y-m-d.
	 * @return string[] Signatures.
	 */
	private static function day_schedules( array $option, $water, $day ) {
		$sigs = array();
		foreach ( (array) ( $option['plans'][ (string) $water ]['log'] ?? array() ) as $entry ) {
			if ( (string) $entry[0] === (string) $day ) {
				$sigs[] = (string) $entry[1];
			}
		}
		array_pop( $sigs );
		return array_values( array_unique( $sigs ) );
	}

	/**
	 * Whether a To do of a water could show a run's dose on at least one
	 * day of a window (pure, ROUND-5 S6.5). A day with no schedule change
	 * logged: yes (its To do is the walk's). A day whose schedule changed:
	 * its To do was drawn on the schedule the day began with or on one it
	 * had before its last change (a change and back, or on, the same day;
	 * the last one may have come after the To do was drawn) — only when
	 * every one of those has a run of that medication, or asks a dose of it
	 * that day by its own days (a run switched off in Settings: the To do
	 * shows the schedule's steps; open_day() reads a morning the same way).
	 * The schedule the day ended on is the stints' (history()): a run it has
	 * not is kept there.
	 *
	 * @param array  $option normalize_option() (plans, bodies).
	 * @param string $water  Water key.
	 * @param string $med    Medication key.
	 * @param string $from   First day of the window (the due day).
	 * @param string $to     Last day of the window ('' or before $from: $from only).
	 * @param string $start  The group's day 1 (the day number of a schedule's own steps).
	 * @return bool
	 */
	private static function run_shown( array $option, $water, $med, $from, $to, $start = '' ) {
		if ( ! Replay::is_date( $from ) ) {
			return true;
		}
		$to  = Replay::is_date( $to ) && strcmp( (string) $to, (string) $from ) > 0 ? (string) $to : (string) $from;
		$log = (array) ( $option['plans'][ (string) $water ]['log'] ?? array() );
		for ( $day = (string) $from, $n = 0; strcmp( $day, $to ) <= 0 && $n < 62; $day = Replay::add_days( $day, 1 ), $n++ ) {
			$changed = false;
			foreach ( $log as $entry ) {
				$changed = $changed || (string) $entry[0] === $day;
			}
			if ( ! $changed ) {
				return true;
			}
			$sigs   = self::day_schedules( $option, $water, $day );
			$before = self::plan_at( $option, $water, Replay::add_days( $day, -1 ) );
			if ( null !== $before ) {
				$sigs[] = (string) $before['sig'];
			}
			$all = true;
			$dn  = Replay::is_date( $start ) ? (int) Replay::day_number( (string) $start, $day ) : 0;
			foreach ( array_unique( $sigs ) as $sig ) {
				$body  = $option['bodies'][ $sig ] ?? null;
				$asked = is_array( $body ) && ! empty( $body['quarantine'] ) && isset( self::runs_of( $body + array( 'sig' => $sig ), $option )[ (string) $med ] );
				foreach ( ! $asked && is_array( $body ) && ! empty( $body['quarantine'] ) && $dn > 0 ? (array) $body['steps'] : array() as $step ) {
					$asked = $asked || ( 'dose' === (string) ( $step['kind'] ?? '' ) && Courses::names_only( $step, (string) $med ) && Protocol::applies( $step, (string) $body['area'] ) && Protocol::is_due( $step, $dn ) );
				}
				$all = $all && $asked;
			}
			if ( $all ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a schedule asks a dose of a medication on a day (pure): it has
	 * a run of it, or one of its own steps doses it that day (run_shown()
	 * reads a schedule the same way).
	 *
	 * @param array  $body   A plan body (+ sig).
	 * @param array  $option normalize_option().
	 * @param string $med    Medication key.
	 * @param string $start  The group's day 1.
	 * @param string $day    Y-m-d.
	 * @return bool
	 */
	private static function asks_dose( array $body, array $option, $med, $start, $day ) {
		if ( empty( $body['quarantine'] ) ) {
			return false;
		}
		if ( isset( self::runs_of( $body, $option )[ (string) $med ] ) ) {
			return true;
		}
		$dn = Replay::is_date( $start ) && Replay::is_date( $day ) ? (int) Replay::day_number( (string) $start, (string) $day ) : 0;
		foreach ( $dn > 0 ? (array) ( $body['steps'] ?? array() ) : array() as $step ) {
			if ( 'dose' === (string) ( $step['kind'] ?? '' ) && Courses::names_only( $step, (string) $med ) && Protocol::applies( $step, (string) ( $body['area'] ?? '' ) ) && Protocol::is_due( $step, $dn ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Record every water's schedule as it is now in the plan log and store
	 * it (a Settings save calls it before and after the change: the old
	 * schedule is logged before the new one, which is dated today). Never
	 * in the way of the save itself.
	 *
	 * @param object     $store     Store: buildings(), tanks().
	 * @param string     $today     Site date.
	 * @param array|null $protocols Settings::protocols() (null = read).
	 * @return void
	 */
	public static function note_plans( $store, $today, $protocols = null ) {
		if ( ! is_object( $store ) || ! method_exists( $store, 'buildings' ) || ! method_exists( $store, 'tanks' ) || ! Replay::is_date( $today ) || ! function_exists( 'update_option' ) ) {
			return;
		}
		try {
			$protocols = is_array( $protocols ) && isset( $protocols['templates'] ) ? $protocols : Settings::protocols();
			$option    = self::ensure_since( (string) $today );
			$now       = array();
			foreach ( self::waters_now( (array) $store->buildings(), (array) $store->tanks(), $protocols ) as $key => $water ) {
				$now[ $key ] = self::plan_body( $water, $option ) + array(
					'label' => (string) $water['label'],
					'type'  => (string) $water['type'],
				);
			}
			$after = self::with_plans( $option, $now, (string) $today );
			if ( $after !== $option ) {
				update_option( self::OPTION, $after, true );
			}
		} catch ( \Throwable $e ) {
			unset( $e ); // The schedule is saved; the log catches up on the next read.
		}
	}

	/**
	 * Store the plan log room() worked out, when it changed (the backstop:
	 * a schedule changed with no save of ours is dated the day it is first
	 * read). Called by the screens that read the room.
	 *
	 * @param array $room room().
	 * @return void
	 */
	public static function keep_plans( array $room ) {
		if ( empty( $room['plans_changed'] ) || ! function_exists( 'update_option' ) || ! function_exists( 'get_option' ) ) {
			return;
		}
		$stored = self::normalize_option( get_option( self::OPTION, null ) );
		if ( (string) $stored['since'] !== (string) ( $room['option']['since'] ?? '' ) ) {
			return; // Another option meanwhile (a test's fresh start): nothing of the old one is written.
		}
		// Read, merge, write: the schedules as this read saw them go onto the log AS STORED NOW — and a water whose log
		// another writer (a Settings save) changed since this read began keeps that writer's log: this read's view of
		// it is older.
		$from = (array) ( $room['option']['from'] ?? array() );
		if ( 5 === count( $from ) ) {
			foreach ( array_keys( (array) $from[0] ) as $water ) {
				if ( ( $stored['plans'][ $water ] ?? null ) !== ( $from[4][ $water ] ?? null ) ) {
					unset( $from[0][ $water ] );
					$from[3][] = $water;
				}
			}
		}
		$after = 5 === count( $from ) ? self::with_plans( $stored, (array) $from[0], (string) $from[1], (string) $from[2], (array) $from[3] ) : array_merge(
			$stored,
			array(
				'plans'  => (array) $room['option']['plans'],
				'bodies' => (array) $room['option']['bodies'],
			)
		);
		if ( $after['plans'] !== $stored['plans'] || $after['bodies'] !== $stored['bodies'] ) {
			$stored['plans']  = $after['plans'];
			$stored['bodies'] = $after['bodies'];
			update_option( self::OPTION, $stored, true );
		}
	}

	/**
	 * The assumption line of one group's run of one medication (pure): the
	 * install day — the only thing ever taken as done is what happened
	 * before 0.46.39 was installed — when the log holds no dose of it
	 * before that day (from the group's day 1, in the water it stood in):
	 * then the plan doses whose window closed before the install day count
	 * as given. When it holds even one, the log is the record and nothing
	 * is assumed ('' ). A schedule save, the button, the day a group was
	 * typed in: none of them is ever an assumption line.
	 *
	 * The log of the install day is what decides: a dose entered on or
	 * after that day (a late entry, an answer's "log it now") counts as a
	 * dose like any other, but never takes the assumption away (READY-5
	 * M1: logging a missed dose must never give a later bath than "Not
	 * done").
	 *
	 * @param string   $since   The install day ('' = none).
	 * @param string   $start   The group's day 1.
	 * @param string[] $doses   Days of the doses that count for it.
	 * @param array    $entered Dose day => the site day its first entry was made ('' or missing = not known: before).
	 * @return string
	 */
	public static function assume_line( $since, $start, array $doses, array $entered = array() ) {
		if ( ! Replay::is_date( $since ) ) {
			return '';
		}
		foreach ( $doses as $day ) {
			$at = (string) ( $entered[ (string) $day ] ?? '' );
			if ( strcmp( (string) $day, (string) $start ) >= 0 && strcmp( (string) $day, (string) $since ) < 0 && ( '' === $at || strcmp( $at, (string) $since ) < 0 ) ) {
				return '';
			}
		}
		return (string) $since;
	}

	/* ============================================================== */
	/*  Settings: the run rules, the finish, counting from today       */
	/* ============================================================== */

	/**
	 * A medication's "Treatment run" as Settings → Medications posts it
	 * (pure): days between doses, still holds up to, doses in a full run
	 * (empty or 0 = no run), the two tick boxes (not sent = off). Every
	 * number is checked; a refusal says which box, in words.
	 *
	 * @param array $raw gap, slack, run, late_red, extra.
	 * @return array{rule: array|null, error: string}
	 */
	public static function rule_from_form( array $raw ) {
		$text  = static function ( $key ) use ( $raw ) {
			return isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ? trim( (string) $raw[ $key ] ) : '';
		};
		$whole = static function ( $value ) {
			return '' !== $value && ctype_digit( $value ) ? (int) $value : null;
		};
		$out   = array(
			'rule'  => null,
			'error' => '',
		);
		$gap   = $whole( $text( 'gap' ) );
		if ( null === $gap || $gap < 1 || $gap > 30 ) {
			$out['error'] = __( 'Days between doses: a whole number from 1 to 30.', 'fishotel-misc-plugin' );
			return $out;
		}
		$slack = $whole( $text( 'slack' ) );
		if ( null !== $slack && $slack < $gap ) {
			$out['error'] = __( '"Still holds up to" cannot be fewer days than "Days between doses".', 'fishotel-misc-plugin' );
			return $out;
		}
		if ( null === $slack || $slack > $gap + 30 ) {
			$out['error'] = __( 'Still holds up to: a whole number of days, at most 30 more than the days between doses.', 'fishotel-misc-plugin' );
			return $out;
		}
		$run = $text( 'run' );
		if ( '' === $run || '0' === $run ) {
			return $out; // No run: a missed dose is an alert and nothing moves.
		}
		$run = $whole( $run );
		if ( null === $run || $run < 1 || $run > 30 ) {
			$out['error'] = __( 'Doses in a full run: a whole number from 1 to 30, or empty for no run.', 'fishotel-misc-plugin' );
			return $out;
		}
		$out['rule'] = array(
			'gap'      => $gap,
			'slack'    => $slack,
			'run'      => $run,
			'late_red' => ! empty( $raw['late_red'] ),
			'extra'    => ! empty( $raw['extra'] ),
		);
		return $out;
	}

	/**
	 * The option with one medication's rule (pure): the seeded rule is
	 * stored as nothing (absent = the seed); no run is 'off' for a
	 * medication that has a seed, nothing for one that has none.
	 *
	 * @param array      $option normalize_option().
	 * @param string     $key    Medication key.
	 * @param array|null $rule   rule_from_form()['rule'].
	 * @return array
	 */
	public static function with_rule( array $option, $key, $rule ) {
		$option = self::normalize_option( $option );
		$key    = (string) $key;
		$seed   = Courses::seed_rule( $key );
		unset( $option['rules'][ $key ] );
		if ( null === $rule ) {
			if ( null !== $seed ) {
				$option['rules'][ $key ] = 'off';
			}
			return $option;
		}
		$rule = Courses::normalize_rule( $rule, $seed );
		if ( null !== $rule && $rule !== $seed ) {
			$option['rules'][ $key ] = $rule;
		}
		return $option;
	}

	/**
	 * Store the option (its first day judged kept, or written now).
	 *
	 * @param array $option normalize_option().
	 * @return void
	 */
	public static function store( array $option ) {
		if ( function_exists( 'update_option' ) ) {
			update_option( self::OPTION, self::normalize_option( $option ), true );
		}
	}

	/**
	 * The option as stored, with its first day judged (written today
	 * when there is none yet).
	 *
	 * @return array normalize_option().
	 */
	public static function stored() {
		return self::ensure_since( Clean_Room::today() );
	}

	/**
	 * "Metronidazole: 6 on this schedule; a full run is 5 — the 6th is a
	 * planned extra." — the read-only sentences beside a template in
	 * Settings (pure): one per medication with a run that the schedule
	 * doses, in the schedule's order; a schedule whose own spacing is not
	 * that run says its days are followed as they are.
	 *
	 * @param array[] $steps  The template's steps.
	 * @param array   $option normalize_option().
	 * @return string[]
	 */
	public static function template_sentences( array $steps, array $option ) {
		if ( Protocol::has_rules( $steps ) ) {
			// Days by a rule (0.46.41): the same for every QT start day, or said for which.
			$said = array();
			foreach ( Protocol::week_starts() as $start ) {
				foreach ( self::template_sentences( Protocol::resolve( $steps, $start ), $option ) as $sentence ) {
					$said[ $sentence ][] = Protocol::weekday_name( Protocol::weekday_of( $start ), true );
				}
			}
			$out = array();
			foreach ( $said as $sentence => $days ) {
				/* translators: 1: weekdays, 2: what holds for them */
				$out[] = 7 === count( $days ) ? $sentence : sprintf( __( 'QT start %1$s: %2$s', 'fishotel-misc-plugin' ), implode( ', ', $days ), $sentence );
			}
			return $out;
		}
		$keys = array();
		foreach ( $steps as $step ) {
			if ( 'dose' !== (string) ( $step['kind'] ?? '' ) || Todo::combo( (string) ( $step['label'] ?? '' ) ) ) {
				continue;
			}
			$key = Protocol::medication_key( (string) ( $step['label'] ?? '' ) );
			if ( null !== $key && ! in_array( (string) $key, $keys, true ) ) {
				$keys[] = (string) $key;
			}
		}
		$out = array();
		foreach ( $keys as $key ) {
			$rule = Courses::rule( $key, $option );
			if ( null === $rule ) {
				continue;
			}
			$plan = Courses::plan( $steps, $key, 'spa', $rule );
			if ( null === $plan ) {
				continue;
			}
			$name  = Protocol::medication_label( $key );
			$name  = '' !== $name ? $name : $key;
			$count = count( $plan['days'] );
			if ( ! $plan['fits'] ) {
				$aparts = array();
				for ( $i = 1; $i < $count; $i++ ) {
					$aparts[] = (string) ( $plan['days'][ $i ] - $plan['days'][ $i - 1 ] );
				}
				$aparts = array_values( array_unique( $aparts ) );
				$last   = array_pop( $aparts );
				$apart  = $aparts ? implode( ', ', $aparts ) . ' ' . __( 'and', 'fishotel-misc-plugin' ) . ' ' . $last : (string) $last;
				$needs  = (int) $rule['slack'] > (int) $rule['gap'] ? sprintf( /* translators: 1: days, 2: days */ __( '%1$d to %2$d', 'fishotel-misc-plugin' ), (int) $rule['gap'], (int) $rule['slack'] ) : (string) (int) $rule['gap'];
				/* translators: 1: medication, 2: "5 and 2", 3: "6 to 7" */
				$out[] = sprintf( __( '%1$s here is %2$s days apart; its run needs %3$s — this schedule\'s days are followed as they are.', 'fishotel-misc-plugin' ), $name, $apart, $needs );
				continue;
			}
			$run = (int) $rule['run'];
			if ( $count > $run ) {
				$nths = array();
				for ( $n = $run + 1; $n <= $count; $n++ ) {
					$nths[] = self::nth( $n );
				}
				$last = array_pop( $nths );
				$list = $nths ? implode( ', ', $nths ) . ' ' . __( 'and', 'fishotel-misc-plugin' ) . ' ' . $last : $last;
				$out[] = 1 === $count - $run
					/* translators: 1: medication, 2: doses on the schedule, 3: doses in a run, 4: "6th" */
					? sprintf( __( '%1$s: %2$d on this schedule; a full run is %3$d — the %4$s is a planned extra.', 'fishotel-misc-plugin' ), $name, $count, $run, $list )
					/* translators: 1: medication, 2: doses on the schedule, 3: doses in a run, 4: "5th and 6th" */
					: sprintf( __( '%1$s: %2$d on this schedule; a full run is %3$d — the %4$s are planned extras.', 'fishotel-misc-plugin' ), $name, $count, $run, $list );
			} elseif ( $count === $run ) {
				/* translators: 1: medication, 2: doses */
				$out[] = sprintf( __( '%1$s: %2$d on this schedule — a full run.', 'fishotel-misc-plugin' ), $name, $count );
			} else {
				/* translators: 1: medication, 2: doses on the schedule, 3: doses in a full run */
				$out[] = sprintf( __( '%1$s: %2$d on this schedule; a full run is %3$d — here the run is %2$d.', 'fishotel-misc-plugin' ), $name, $count, $run );
			}
		}
		return $out;
	}

	/**
	 * "1st", "2nd", "3rd", "6th", "11th", "22nd".
	 *
	 * @param int $n Number.
	 * @return string
	 */
	private static function nth( $n ) {
		$n    = (int) $n;
		$tens = $n % 100;
		if ( $tens >= 11 && $tens <= 13 ) {
			return $n . 'th';
		}
		$ends = array( 1 => 'st', 2 => 'nd', 3 => 'rd' );
		return $n . ( $ends[ $n % 10 ] ?? 'th' );
	}

	/* ============================================================== */
	/*  The marker an answer note carries                              */
	/* ============================================================== */

	/**
	 * The hidden part of an answer note: " · missed:skip|b12|copper%20test|2026-12-14".
	 *
	 * @param string $verb    skip|late|noextra|hadcu.
	 * @param string $water   'b12' / 's40'.
	 * @param string $subject A step key, 'course:<medication>' or COPPER_START.
	 * @param string $due     Y-m-d.
	 * @param string $extra   A day (late), or the groups it answers for: "345,346", or "345@2026-12-06,s12@…"
	 *                        when each has its own due day (a run line); '' = none.
	 * @return string
	 */
	public static function marker( $verb, $water, $subject, $due, $extra = '' ) {
		$parts = array( (string) $verb, (string) $water, rawurlencode( (string) $subject ), (string) $due );
		if ( '' !== (string) $extra ) {
			$parts[] = rawurlencode( (string) $extra );
		}
		return self::MARK . implode( '|', $parts );
	}

	/**
	 * The hidden part of a "taken back" note: " · missed:off|#8812".
	 *
	 * @param int $row_id The answer row taken back.
	 * @return string
	 */
	public static function marker_off( $row_id ) {
		return self::MARK . 'off|#' . (int) $row_id;
	}

	/**
	 * Read a note's marker (pure): null when it carries none (or a broken
	 * one — such a note is an ordinary note).
	 *
	 * @param string $note Log note.
	 * @return array{verb: string, water: string, subject: string, due: string, extra: string, of: int}|null
	 */
	public static function parse( $note ) {
		$note = (string) $note;
		$at   = strrpos( $note, self::MARK );
		if ( false === $at ) {
			return null;
		}
		$parts = explode( '|', substr( $note, $at + strlen( self::MARK ) ) );
		$verb  = (string) $parts[0];
		if ( ! in_array( $verb, self::VERBS, true ) ) {
			return null;
		}
		if ( 'off' === $verb ) {
			$id = isset( $parts[1] ) ? (string) $parts[1] : '';
			if ( 2 !== count( $parts ) || '#' !== substr( $id, 0, 1 ) || ! ctype_digit( substr( $id, 1 ) ) || (int) substr( $id, 1 ) <= 0 ) {
				return null;
			}
			return array(
				'verb'    => 'off',
				'water'   => '',
				'subject' => '',
				'due'     => '',
				'extra'   => '',
				'of'      => (int) substr( $id, 1 ),
			);
		}
		if ( count( $parts ) < 4 || count( $parts ) > 5 ) {
			return null;
		}
		$water   = (string) $parts[1];
		$subject = rawurldecode( (string) $parts[2] );
		$due     = (string) $parts[3];
		if ( 1 !== preg_match( '/^[bs][1-9][0-9]*$/', $water ) || '' === trim( $subject ) || ! Replay::is_date( $due ) ) {
			return null;
		}
		return array(
			'verb'    => $verb,
			'water'   => $water,
			'subject' => $subject,
			'due'     => $due,
			'extra'   => isset( $parts[4] ) ? rawurldecode( (string) $parts[4] ) : '',
			'of'      => 0,
		);
	}

	/**
	 * A note without its marker (what History shows): the sentence.
	 *
	 * @param string $note Log note.
	 * @return string
	 */
	public static function strip( $note ) {
		$note = (string) $note;
		if ( null === self::parse( $note ) ) {
			return $note;
		}
		return rtrim( substr( $note, 0, (int) strrpos( $note, self::MARK ) ) );
	}

	/* ============================================================== */
	/*  Where a group stood                                            */
	/* ============================================================== */

	/**
	 * The water key of a tank: 'b<building id>' for a building whose tanks
	 * share water, 's<setup id>' for a slot of the own-water building (the
	 * setup that stood there — a new setup is new water), '' when unknown.
	 *
	 * @param array $tank     Hydrated tank (building_id, own_water / building).
	 * @param int   $setup_id The slot's setup (0 = none known).
	 * @return string
	 */
	public static function water_key( array $tank, $setup_id = 0 ) {
		if ( Layout::is_slot( $tank ) ) {
			return (int) $setup_id > 0 ? 's' . (int) $setup_id : '';
		}
		$building = (int) ( $tank['building_id'] ?? 0 );
		return $building > 0 ? 'b' . $building : '';
	}

	/**
	 * Where a group stood, day by day: [[from_date, water_key], …], oldest
	 * first — one entry each time it came into other water. A move between
	 * two tanks of one building keeps the same water (no entry). The tank
	 * after each event is what Replay::state() says for the events up to
	 * it (the same code every screen uses, splits included); a move that was
	 * undone, and its undo, are left out (it never stood there).
	 *
	 * @param array                     $stay   The group (checkin_date, qt_start_date, tank_id).
	 * @param array[]                   $events Its events (any order; clock_events()).
	 * @param array[]                   $tanks  Hydrated tanks (id, building_id, own_water, setup).
	 * @param \DateTimeZone|string|null $tz     Site zone (null = Clean_Room::timezone()).
	 * @return array[] [ [ 'Y-m-d', 'b12' ], … ]
	 */
	public static function timeline( array $stay, array $events, array $tanks, $tz = null ) {
		$tz    = null === $tz ? Clean_Room::timezone() : $tz;
		$by_id = array();
		foreach ( $tanks as $tank ) {
			$by_id[ (int) ( $tank['id'] ?? 0 ) ] = $tank;
		}

		$undone = Replay::undone_ids( $events );
		$mine   = array();
		foreach ( Replay::sort_events( $events ) as $event ) {
			if ( isset( $stay['id'] ) && (int) ( $event['stay_id'] ?? $stay['id'] ) !== (int) $stay['id'] ) {
				continue;
			}
			if ( in_array( (int) ( $event['id'] ?? 0 ), $undone, true ) || 0 === strpos( (string) ( $event['note'] ?? '' ), Replay::NOTE_UNDO ) ) {
				continue;
			}
			$mine[] = $event;
		}

		$base = array( 'checkin_date' => $stay['checkin_date'] ?? null );
		$out  = array();
		$prev = null;
		$seen = array();
		foreach ( $mine as $at => $event ) {
			$seen[] = $event;
			if ( empty( $event['to_tank_id'] ) ) {
				continue;
			}
			$date  = Replay::event_day( $event, $tz );
			$state = Replay::state( $base, $seen, '' !== $date ? $date : (string) ( $stay['checkin_date'] ?? '' ), array( 'tz' => $tz ) );
			$tank  = (int) ( $state['tank_id'] ?? 0 );
			if ( $tank <= 0 || ! isset( $by_id[ $tank ] ) || '' === $date ) {
				continue;
			}
			$key = self::water_key( $by_id[ $tank ], Store::stay_setup( array( 'events' => $seen ), $tank ) );
			if ( '' === $key || $key === $prev ) {
				continue;
			}
			$out[] = array( $date, $key );
			$prev  = $key;
		}

		if ( ! $out ) {
			// No event says where it went in: where it is now, since it was received.
			$tank = (int) ( $stay['tank_id'] ?? 0 );
			$from = Replay::is_date( $stay['checkin_date'] ?? null ) ? (string) $stay['checkin_date'] : (string) ( $stay['qt_start_date'] ?? '' );
			if ( $tank > 0 && isset( $by_id[ $tank ] ) && Replay::is_date( $from ) ) {
				$setup = isset( $by_id[ $tank ]['setup']['id'] ) ? (int) $by_id[ $tank ]['setup']['id'] : 0;
				$key   = self::water_key( $by_id[ $tank ], $setup );
				if ( '' !== $key ) {
					$out[] = array( $from, $key );
				}
			}
		}
		return $out;
	}

	/**
	 * The water a group was in at the end of a day ('' = none yet).
	 *
	 * @param array[] $timeline timeline().
	 * @param string  $date     Y-m-d.
	 * @return string
	 */
	public static function water_on( array $timeline, $date ) {
		$key = '';
		foreach ( $timeline as $entry ) {
			if ( strcmp( (string) $entry[0], (string) $date ) > 0 ) {
				break;
			}
			$key = (string) $entry[1];
		}
		return $key;
	}

	/**
	 * Every water a group stood in during a day (it may have moved that
	 * day): the one it started the day in and each it came into that day.
	 *
	 * @param array[] $timeline timeline().
	 * @param string  $date     Y-m-d.
	 * @return string[]
	 */
	public static function waters_on( array $timeline, $date ) {
		$out   = array();
		$start = '';
		foreach ( $timeline as $entry ) {
			$cmp = strcmp( (string) $entry[0], (string) $date );
			if ( $cmp < 0 ) {
				$start = (string) $entry[1];
			} elseif ( 0 === $cmp ) {
				$out[] = (string) $entry[1];
			}
		}
		if ( '' !== $start ) {
			array_unshift( $out, $start );
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * The day a group last came into a water, on or before a day it stood
	 * in it ('' = never).
	 *
	 * @param array[] $timeline timeline().
	 * @param string  $water    Water key.
	 * @param string  $date     Y-m-d.
	 * @return string
	 */
	public static function came_into( array $timeline, $water, $date ) {
		$out = '';
		foreach ( $timeline as $entry ) {
			if ( strcmp( (string) $entry[0], (string) $date ) > 0 ) {
				break;
			}
			if ( (string) $water === (string) $entry[1] ) {
				$out = (string) $entry[0];
			}
		}
		return $out;
	}

	/* ============================================================== */
	/*  Copper starts the QT                                           */
	/* ============================================================== */

	/**
	 * Whether a water key is a temporary tank's: a slot of the own-water
	 * building ('s<setup id>' — water_key() gives it to Layout::is_slot()
	 * tanks only). The one test the missed-steps code uses for "not a Spa
	 * building's system" (0.46.39 checks fish in Spa buildings only).
	 *
	 * @param string $water Water key.
	 * @return bool
	 */
	public static function is_tank( $water ) {
		return 0 === strpos( (string) $water, 's' );
	}

	/**
	 * A group's timeline as room() reads it (pure): timeline() of its
	 * events up to today; with no record of where it went in, the water it
	 * stands in since its QT start; when no record says it is where the
	 * room has it, there from today.
	 *
	 * @param array  $stay           The group (id, checkin_date, qt_start_date, tank_id).
	 * @param string $key            The water it stands in now.
	 * @param array  $events_by_stay Stay id => events.
	 * @param array  $by_id          Tanks by id.
	 * @param string $today          Site date.
	 * @param mixed  $tz             Zone.
	 * @return array[]
	 */
	private static function stay_line( array $stay, $key, array $events_by_stay, array $by_id, $today, $tz ) {
		if ( ! empty( $stay['early'] ) ) {
			return array( array( (string) $stay['checkin_date'], (string) $key ) ); // Not checked in yet (0.46.42): in that water since Received, as its check-in will write it.
		}
		$start  = Replay::is_date( $stay['qt_start_date'] ?? null ) ? (string) $stay['qt_start_date'] : (string) ( $stay['checkin_date'] ?? '' );
		$events = array();
		foreach ( $events_by_stay[ (int) $stay['id'] ] ?? array() as $event ) {
			// What happened by today (a day read again later never sees what came after it).
			if ( strcmp( Replay::event_day( $event, $tz ), (string) $today ) <= 0 ) {
				$events[] = $event;
			}
		}
		$line = self::timeline( $stay, $events, array_values( $by_id ), $tz );
		if ( ! $line ) {
			$line = array( array( $start, (string) $key ) ); // No record says where it went in: here, since its QT start.
		} elseif ( (string) $key !== self::water_on( $line, $today ) ) {
			$line[] = array( (string) $today, (string) $key ); // The room has it here and no record says since when: from today.
		}
		return $line;
	}

	/**
	 * The day a group's day numbers count from (pure): its QT start, else
	 * its Received day.
	 *
	 * @param array $stay The group (qt_start_date, checkin_date).
	 * @return string
	 */
	private static function start_of( array $stay ) {
		return Replay::is_date( $stay['qt_start_date'] ?? null ) ? (string) $stay['qt_start_date'] : (string) ( $stay['checkin_date'] ?? '' );
	}

	/**
	 * The gate (pure, worked out once per read, before anything else of the
	 * missed-steps code looks at a group; from the stays, their events, the
	 * stored QT starts and the plan log only — never from a row of the tank
	 * log): '' when the group is judged; else why not —
	 * - 'past': a past order — its planned bath / move day (no shift), on
	 *   the schedule its water had on the morning of the install day, came
	 *   before the install day. Never flagged, never listed;
	 * - 'tank': it stood in a temporary tank (is_tank()) on a day from its
	 *   QT start up to today;
	 * - 'moved': it stood in more than one water from its QT start up to
	 *   today — moved from one Spa building to another (a move between two
	 *   tanks of one building is the same water);
	 * - 'join': it came into a quarantine already running (joiner()).
	 * One batch in one Spa building from its QT start is what the owner
	 * does; the other three read exactly as before 0.46.39. A water counts
	 * when the group stood in it on a day from its QT start to today (left
	 * on its QT start day: it counts). A group whose QT start is still to
	 * come is judged (nothing of it is judged until then: water()).
	 *
	 * @param array   $stay   The group (id, qt_start_date, checkin_date).
	 * @param array[] $line   stay_line().
	 * @param string  $today  Site date.
	 * @param array   $option normalize_option() with the plan log (since).
	 * @param array   $waters Every water (a water the plan log does not know: as it is now).
	 * @param array   $others Every group: id => [ start_of(), stay_line() / timeline(), with fish on a day (callable), first_known() ].
	 * @return string '' | 'past' | 'tank' | 'moved' | 'join'
	 */
	private static function judged( array $stay, array $line, $today, array $option, array $waters, array $others = array() ) {
		$start = self::start_of( $stay );
		if ( ! Replay::is_date( $start ) || strcmp( $start, (string) $today ) > 0 ) {
			return '';
		}
		$entries = array_values( $line );
		$since   = (string) ( $option['since'] ?? '' );
		if ( $entries && Replay::is_date( $since ) && strcmp( $start, $since ) < 0 ) {
			// The morning of the install day: the water it ended the day before in, that water's schedule then.
			$eve  = Replay::add_days( $since, -1 );
			$w    = self::water_on( $entries, $eve );
			$w    = '' !== $w ? $w : (string) $entries[0][1];
			$then = self::plan_at( $option, $w, $eve );
			$then = null !== $then ? $then : ( $waters[ $w ] ?? null );
			$end  = is_array( $then ) ? self::end_day( Protocol::resolve( (array) $then['steps'], $start ) ) : 0;
			// (In a temporary tank that morning: 0.46.38's day there — Line_Dates::finished_plan() — counts from the
			// tank's day 1, unless that lands before the group's own day 1.)
			$day = $end > 0 ? Replay::add_days( $start, $end - 1 ) : '';
			if ( $end > 0 && self::is_tank( $w ) && is_array( $then ) && Replay::is_date( $then['start'] ?? null ) ) {
				$at  = Replay::add_days( (string) $then['start'], self::end_day( Protocol::resolve( (array) $then['steps'], (string) $then['start'] ) ) - 1 );
				$day = strcmp( $at, $start ) >= 0 ? $at : $day;
			}
			if ( '' !== $day && strcmp( $day, $since ) < 0 ) {
				return 'past';
			}
		}
		$span = self::span( $entries, $start, $today );
		foreach ( $span as $entry ) {
			if ( self::is_tank( $entry[1] ) ) {
				return 'tank';
			}
		}
		if ( count( array_unique( array_column( $span, 1 ) ) ) > 1 ) {
			return 'moved';
		}
		return $span && '' !== self::joiner( (int) ( $stay['id'] ?? 0 ), $start, (string) $span[0][1], $others, $option, $waters ) ? 'join' : '';
	}

	/**
	 * The entries of a group's timeline it stood in on a day from its QT
	 * start up to today (pure): began on or before today, ended on or after
	 * the QT start day.
	 *
	 * @param array[] $entries stay_line().
	 * @param string  $start   Its start_of().
	 * @param string  $today   Site date.
	 * @return array[]
	 */
	private static function span( array $entries, $start, $today ) {
		$out     = array();
		$entries = array_values( $entries );
		foreach ( $entries as $i => $entry ) {
			$to = isset( $entries[ $i + 1 ] ) ? (string) $entries[ $i + 1 ][0] : (string) $today;
			if ( strcmp( (string) $entry[0], (string) $today ) <= 0 && strcmp( $to, (string) $start ) >= 0 ) {
				$out[] = $entry;
			}
		}
		return $out;
	}

	/**
	 * Whether a group of one water came into a quarantine already running
	 * there (pure; the owner never adds fish to a quarantine once it
	 * started): another group — open, out of quarantine or closed — whose
	 * QT start came before this group's (D) stood in that water at the end
	 * of D − 1 with fish in it, and D is not after that group's planned
	 * bath / move day there (its QT start + the end day − 1 of the schedule
	 * the water had on D − 1; no shift: a quarantine running late is not
	 * one a group comes into). A group whose QT has not started (held, no
	 * copper) runs from its stored QT start. Two groups with one QT start
	 * are not joiners of each other.
	 *
	 * A group put in later (its first record typed on a later day than
	 * this group's — first_known() — and than this group's QT start) and
	 * dated back never makes this group a joiner: the owner's batch was
	 * there, checked and asked, before that group was typed, and a group
	 * typed in dated back is never a
	 * reason for a real missed step to go away unanswered (the merged
	 * 0.46.39 on 0.46.38.1, whose phone unpack dates the fish the Received
	 * day up to 14 days back). Such a group — first typed on K, after its
	 * own D — is itself the joiner when another group typed before K
	 * started before K, stood in that water at the end of K − 1 with fish,
	 * and K is not after that group's planned bath / move day there (the
	 * same test, with K for D) — but never because of a group with the
	 * same QT start D: one QT start in one water is one batch, whenever its
	 * groups were typed in (0.46.39.1; the owner: "Same day per building" —
	 * he types fish in days after they went into the tanks, dated to the day
	 * the building's quarantine started). A group typed before its own QT start
	 * (Start QT late, a hold answer, a QT-start edit) counts a group typed
	 * up to that QT start as before. Two groups first typed on the same
	 * day are never told apart by typing: their QT starts decide, as
	 * before. A group with no typing day known reads as before.
	 *
	 * @param int    $id     The group.
	 * @param string $start  Its start_of() (D).
	 * @param string $w      Its water.
	 * @param array  $others Every group: id => [ start_of(), timeline, with fish on a day (callable), first_known() ].
	 * @param array  $option normalize_option() with the plan log.
	 * @param array  $waters Every water (a water the plan log does not know: as it is now).
	 * @param array  $who    Set to the groups (ids) whose quarantine it came into on that day (0.46.39.1: the Not checked line names them).
	 * @return string '' (not a joiner), else the day it came in: D, or K for a group put in later dated back.
	 */
	private static function joiner( $id, $start, $w, array $others, array $option, array $waters, &$who = null ) {
		$who   = array();
		$known = (string) ( $others[ (int) $id ][3] ?? '' );
		$tests = array( (string) $start => false );
		if ( Replay::is_date( $known ) && strcmp( $known, (string) $start ) > 0 ) {
			$tests[ $known ] = true;
		}
		foreach ( $tests as $day => $late ) {
			$day  = (string) $day;
			$eve  = Replay::add_days( $day, -1 );
			$then = self::plan_at( $option, (string) $w, $eve );
			$then = null !== $then ? $then : ( $waters[ (string) $w ] ?? null );
			$found = array();
			foreach ( $others as $other => $info ) {
				if ( (int) $other === (int) $id || ! Replay::is_date( $info[0] ) || strcmp( (string) $info[0], $day ) >= 0 ) {
					continue;
				}
				if ( $late && (string) $info[0] === (string) $start ) {
					continue; // One QT start in one water is one batch, whenever its groups were typed in (the owner: "Same day per building").
				}
				$typed = (string) ( $info[3] ?? '' );
				if ( Replay::is_date( $typed ) && Replay::is_date( $known ) && ( $late ? strcmp( $typed, $known ) >= 0 : strcmp( $typed, max( $known, (string) $start ) ) > 0 ) ) {
					continue; // Typed in after this group and after its QT start: never a quarantine this group came into.
				}
				$end = is_array( $then ) ? self::end_day( Protocol::resolve( (array) $then['steps'], (string) $info[0] ) ) : 0; // On that group's own days.
				if ( self::water_on( (array) $info[1], $eve ) === (string) $w && ( ! isset( $info[2] ) || ( $info[2] )( $eve ) ) && ( $end <= 0 || strcmp( $day, Replay::add_days( (string) $info[0], $end - 1 ) ) <= 0 ) ) {
					$found[] = (int) $other;
				}
			}
			if ( $found ) {
				$who = $found;
				return $day;
			}
		}
		return '';
	}

	/**
	 * One entry of the Not checked list (pure): { id, text } — "Test Goby ·
	 * order 2026-4 · in TEMP 1 · 901 since 12-13-26", "… · back in
	 * Building 500, was in TEMP 2 · 902", "… · moved from Building 500 to
	 * Building 600 on 12-15-26" (its first move from its QT start), or
	 * "… · came into Building 500 on 12-16-26, where a quarantine was
	 * already running" ("started QT in Building 500 on …" when it stood
	 * there before its QT start).
	 *
	 * @param array   $stay   The group.
	 * @param array[] $line   stay_line().
	 * @param string  $key    The water it stands in now.
	 * @param array   $waters Every water (label).
	 * @param string  $today  Site date.
	 * @param string  $why    judged(): 'tank', 'moved' or 'join'.
	 * @param array   $others judged()'s (a joiner put in later, dated back: "put in on 12-20-26 (dated 12-10-26) into
	 *                        Building 500, where a quarantine was already running").
	 * @param array   $option normalize_option() with the plan log.
	 * Since 0.46.39.1 also: name (the fish), ref (its fish order, '' none)
	 * and reason — the words after the name, with the batch a joiner came
	 * into named ("… where fish order 2026-T2 was already in quarantine (QT
	 * start 12-11-26)"); the block shows one line per fish order and reason
	 * (not_checked_lines()). text stays as it was.
	 *
	 * @return array{id: int, text: string, name: string, ref: string, reason: string}
	 */
	private static function not_checked_entry( array $stay, array $line, $key, array $waters, $today, $why = 'tank', array $others = array(), array $option = array() ) {
		$name = '' !== (string) ( $stay['species'] ?? '' ) ? (string) $stay['species'] : __( 'fish', 'fishotel-misc-plugin' );
		$fish = $name;
		$ref  = (string) ( $stay['batch_order_ref'] ?? '' );
		$why_words = null;
		if ( '' !== (string) ( $stay['batch_order_ref'] ?? '' ) ) {
			/* translators: %s: fish order ref */
			$name .= ' · ' . sprintf( __( 'order %s', 'fishotel-misc-plugin' ), (string) $stay['batch_order_ref'] );
		}
		$label = static function ( $w ) use ( $waters ) {
			return isset( $waters[ $w ] ) ? (string) $waters[ $w ]['label'] : __( 'a temporary tank', 'fishotel-misc-plugin' );
		};
		$span = self::span( $line, self::start_of( $stay ), $today );
		if ( 'join' === $why ) {
			// The day it came into that water and stayed: before its QT start (the QT start typed later), the words say
			// what happened on the QT start day — it started there — never that it came then.
			$w  = (string) ( $span[0][1] ?? $key );
			$in = '';
			foreach ( $line as $entry ) {
				if ( strcmp( (string) $entry[0], (string) self::start_of( $stay ) ) > 0 ) {
					break;
				}
				$in = (string) $entry[1] !== $w ? '' : ( '' === $in ? (string) $entry[0] : $in );
			}
			$who   = array();
			$came  = $others ? self::joiner( (int) $stay['id'], self::start_of( $stay ), $w, $others, $option, $waters, $who ) : '';
			$batch = self::batch_words( $who, $others );
			$where = Replay::is_date( $came ) && strcmp( $came, (string) self::start_of( $stay ) ) > 0
				/* translators: 1: date it was typed in, 2: date it is dated, 3: building */
				? sprintf( __( 'put in on %1$s (dated %2$s) into %3$s, where a quarantine was already running', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $came ), \FisHotel\Misc\Dates::us( self::start_of( $stay ) ), $label( $w ) )
				: ( Replay::is_date( $in ) && strcmp( $in, (string) self::start_of( $stay ) ) < 0
				/* translators: 1: building, 2: date */
				? sprintf( __( 'started QT in %1$s on %2$s, where a quarantine was already running', 'fishotel-misc-plugin' ), $label( $w ), \FisHotel\Misc\Dates::us( self::start_of( $stay ) ) )
				/* translators: 1: building, 2: date */
				: sprintf( __( 'came into %1$s on %2$s, where a quarantine was already running', 'fishotel-misc-plugin' ), $label( $w ), \FisHotel\Misc\Dates::us( self::start_of( $stay ) ) ) );
			$why_words = '' === $batch ? $where : str_replace( __( 'where a quarantine was already running', 'fishotel-misc-plugin' ), $batch, $where );
		} elseif ( 'moved' === $why && count( $span ) > 1 ) {
			/* translators: 1: building, 2: building, 3: date */
			$where = sprintf( __( 'moved from %1$s to %2$s on %3$s', 'fishotel-misc-plugin' ), $label( (string) $span[0][1] ), $label( (string) $span[1][1] ), \FisHotel\Misc\Dates::us( (string) $span[1][0] ) );
		} elseif ( self::is_tank( $key ) ) {
			/* translators: 1: tank, 2: date */
			$where = sprintf( __( 'in %1$s since %2$s', 'fishotel-misc-plugin' ), $label( $key ), \FisHotel\Misc\Dates::us( self::came_into( $line, $key, $today ) ) );
		} else {
			$was = '';
			foreach ( $line as $entry ) {
				$was = self::is_tank( $entry[1] ) ? (string) $entry[1] : $was;
			}
			/* translators: 1: building, 2: tank */
			$where = sprintf( __( 'back in %1$s, was in %2$s', 'fishotel-misc-plugin' ), $label( $key ), $label( $was ) );
		}
		return array(
			'id'     => (int) $stay['id'],
			'text'   => $name . ' · ' . $where,
			'name'   => $fish,
			'ref'    => $ref,
			'reason' => null !== $why_words ? $why_words : $where,
		) + ( ! empty( $stay['early'] ) ? array( 'early' => true ) : array() );
	}

	/**
	 * The batch a joiner came into, in words (pure; '' when none is known):
	 * "where fish order 2026-T2 was already in quarantine (QT start
	 * 12-11-26)" — its fish order(s), else the fish's name; at most three
	 * named, the rest counted; every QT start of them.
	 *
	 * @param int[] $who    joiner()'s groups.
	 * @param array $others room()'s: id => [ start, timeline, alive, typed, [ ref, name ] ].
	 * @return string
	 */
	private static function batch_words( array $who, array $others ) {
		$names  = array();
		$starts = array();
		foreach ( $who as $id ) {
			$info = $others[ (int) $id ] ?? null;
			if ( ! is_array( $info ) ) {
				continue;
			}
			$ref  = (string) ( $info[4][0] ?? '' );
			$fish = (string) ( $info[4][1] ?? '' );
			/* translators: %s: fish order ref */
			$one = '' !== $ref ? sprintf( __( 'fish order %s', 'fishotel-misc-plugin' ), $ref ) : ( '' !== $fish ? $fish : __( 'fish', 'fishotel-misc-plugin' ) );
			if ( ! in_array( $one, $names, true ) ) {
				$names[] = $one;
			}
			if ( Replay::is_date( $info[0] ) && ! in_array( (string) $info[0], $starts, true ) ) {
				$starts[] = (string) $info[0];
			}
		}
		if ( ! $names ) {
			return '';
		}
		sort( $starts );
		$more = count( $names ) - 3;
		$list = array_slice( $names, 0, 3 );
		if ( $more > 0 ) {
			/* translators: %d: how many more */
			$list[] = sprintf( _n( '%d more', '%d more', $more, 'fishotel-misc-plugin' ), $more );
		}
		$and  = static function ( array $parts ) {
			$last = array_pop( $parts );
			/* translators: 1: a list, 2: its last part */
			return $parts ? sprintf( __( '%1$s and %2$s', 'fishotel-misc-plugin' ), implode( ', ', $parts ), $last ) : (string) $last;
		};
		$days = $and( array_map( array( \FisHotel\Misc\Dates::class, 'us' ), $starts ) );
		return 1 === count( $list )
			/* translators: 1: fish order or fish, 2: date(s) */
			? sprintf( _n( 'where %1$s was already in quarantine (QT start %2$s)', 'where %1$s was already in quarantine (QT starts %2$s)', count( $starts ), 'fishotel-misc-plugin' ), $list[0], $days )
			/* translators: 1: fish orders or fish, 2: date(s) */
			: sprintf( _n( 'where %1$s were already in quarantine (QT start %2$s)', 'where %1$s were already in quarantine (QT starts %2$s)', count( $starts ), 'fishotel-misc-plugin' ), $and( $list ), $days );
	}

	/**
	 * The Not checked block, one line per fish order (else per fish name),
	 * reason and its dates (pure; 0.46.39.1 — 45 groups of one fish order
	 * put in one day are ONE line, never 45): text ("Fish order 2026-T3 ·
	 * 45 groups · put in on …", "Fish order 2026-T3 · Test Goby · …" for
	 * one group, "Test Goby · 2 groups · …" with no fish order), count,
	 * fish (name, groups, text "Test Goby × 3 groups"; by name), ids, more
	 * ("Show the 45 groups"; '' for a line of one group or of a fish with
	 * no fish order). In the order the groups are listed.
	 *
	 * @param array $missed room() (not_checked; not_checked_lines when there).
	 * @return array[]
	 */
	public static function not_checked_lines( array $missed ) {
		if ( isset( $missed['not_checked_lines'] ) && is_array( $missed['not_checked_lines'] ) ) {
			return $missed['not_checked_lines'];
		}
		$by = array();
		foreach ( (array) ( $missed['not_checked'] ?? array() ) as $entry ) {
			$entry = (array) $entry;
			if ( ! isset( $entry['reason'] ) ) {
				$by[ 't|' . count( $by ) ] = array( 'text' => (string) ( $entry['text'] ?? '' ), 'ref' => '', 'reason' => '', 'fish' => array(), 'ids' => array( (int) ( $entry['id'] ?? 0 ) ), 'plain' => true );
				continue;
			}
			$ref  = (string) ( $entry['ref'] ?? '' );
			$name = (string) ( $entry['name'] ?? '' );
			$key  = ( '' !== $ref ? 'r|' . $ref : 'n|' . $name ) . '|' . (string) $entry['reason'] . ( ! empty( $entry['early'] ) ? '|early' : '' );
			if ( ! isset( $by[ $key ] ) ) {
				$by[ $key ] = array( 'text' => '', 'ref' => $ref, 'reason' => (string) $entry['reason'], 'fish' => array(), 'ids' => array(), 'plain' => false );
			}
			$by[ $key ]['fish'][ $name ] = ( $by[ $key ]['fish'][ $name ] ?? 0 ) + 1;
			$by[ $key ]['ids'][]         = (int) ( $entry['id'] ?? 0 );
		}
		$out = array();
		foreach ( $by as $line ) {
			$count = count( $line['ids'] );
			$fish  = $line['fish'];
			uksort( $fish, 'strnatcasecmp' );
			$names = array_map( 'strval', array_keys( $fish ) );
			/* translators: %d: how many groups */
			$groups = sprintf( _n( '%d group', '%d groups', $count, 'fishotel-misc-plugin' ), $count );
			if ( $line['plain'] ) {
				$text = $line['text'];
			} elseif ( '' !== $line['ref'] ) {
				/* translators: 1: fish order ref, 2: one fish name or how many groups, 3: why */
				$text = sprintf( __( 'Fish order %1$s · %2$s · %3$s', 'fishotel-misc-plugin' ), $line['ref'], 1 === $count ? $names[0] : $groups, $line['reason'] );
			} else {
				$text = $names[0] . ' · ' . ( 1 === $count ? '' : $groups . ' · ' ) . $line['reason'];
			}
			$list = array();
			foreach ( $fish as $name => $n ) {
				/* translators: 1: fish name, 2: how many groups */
				$list[] = array( 'name' => (string) $name, 'groups' => (int) $n, 'text' => 1 === (int) $n ? (string) $name : sprintf( _n( '%1$s × %2$d group', '%1$s × %2$d groups', (int) $n, 'fishotel-misc-plugin' ), (string) $name, (int) $n ) );
			}
			$out[] = array(
				'text'  => $text,
				'count' => $count,
				'fish'  => $list,
				'ids'   => $line['ids'],
				/* translators: %d: how many groups */
				'more'  => ! $line['plain'] && '' !== $line['ref'] && $count > 1 ? sprintf( _n( 'Show the %d group', 'Show the %d groups', $count, 'fishotel-misc-plugin' ), $count ) : '',
			);
		}
		return $out;
	}

	/**
	 * The Not checked block's words (pure; '' when nobody is on the list):
	 * quiet, never red, never counted, no answer — so the owner never takes
	 * these fish as checked.
	 *
	 * @param array $missed room() (not_checked).
	 * @return string
	 */
	public static function not_checked_text( array $missed ) {
		$list = array_column( self::not_checked_lines( $missed ), 'text' );
		if ( ! $list ) {
			return '';
		}
		return self::not_checked_head() . ' ' . implode( '; ', $list ) . '. ' . self::not_checked_foot();
	}

	/** The Not checked block's opening words (0.46.39.1). */
	public static function not_checked_head() {
		return __( 'Not checked for missed steps:', 'fishotel-misc-plugin' );
	}

	/** The Not checked block's last words. */
	public static function not_checked_foot() {
		return __( 'Count their doses by hand.', 'fishotel-misc-plugin' );
	}

	/**
	 * The Not checked block for the desk To do (0.46.39.1; '' when nobody
	 * is on the list): quiet, never red, never counted, no answer — the
	 * opening words, one line per fish order and reason
	 * (not_checked_lines()), under a line of several groups of one fish
	 * order a closed native details ("Show the 45 groups": fish name × how
	 * many groups, by name), and "Count their doses by hand." once. Every
	 * word escaped.
	 *
	 * @param array $missed room() (not_checked).
	 * @return string HTML.
	 */
	public static function not_checked_html( array $missed ) {
		$lines = self::not_checked_lines( $missed );
		if ( ! $lines ) {
			return '';
		}
		$out = '<div class="fh-cr-missed-unchecked"><p class="fh-cr-missed-unchecked__head">' . esc_html( self::not_checked_head() ) . '</p><ul class="fh-cr-missed-unchecked__lines">';
		foreach ( $lines as $line ) {
			$out .= '<li>' . esc_html( (string) $line['text'] );
			if ( '' !== (string) $line['more'] ) {
				$out .= '<details class="fh-cr-missed-unchecked__fish"><summary>' . esc_html( (string) $line['more'] ) . '</summary><ul>';
				foreach ( (array) $line['fish'] as $fish ) {
					$out .= '<li>' . esc_html( (string) $fish['text'] ) . '</li>';
				}
				$out .= '</ul></details>';
			}
			$out .= '</li>';
		}
		return $out . '</ul><p class="fh-cr-missed-unchecked__foot">' . esc_html( self::not_checked_foot() ) . "</p></div>\n";
	}

	/**
	 * Whether copper went into a water on a day (pure): a dose of copper,
	 * or a copper reading at or above the level of the first copper step.
	 *
	 * @param array[] $rows  The water's rows of that day.
	 * @param float   $level The first copper step's level (2.0).
	 * @return bool
	 */
	public static function copper_in( array $rows, $level ) {
		foreach ( $rows as $row ) {
			$kind = (string) ( $row['kind'] ?? '' );
			if ( 'dose' === $kind && 'copper' === Protocol::medication_key( (string) ( $row['note'] ?? '' ) ) ) {
				return true;
			}
			if ( 'copper' === $kind && isset( $row['value'] ) && null !== $row['value'] && is_numeric( $row['value'] ) && (float) $row['value'] + 0.0001 >= (float) $level ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a group's quarantine has started (pure): copper went into its
	 * water on its QT start day S (copper_in()). Only the first day bumps:
	 * with no copper on S the group is held — it adds no day to any list and
	 * nothing else of it is judged — until its QT start is moved to the day
	 * copper really went in. A day before $fence is not judged (ok).
	 *
	 * @param array  $group               start (or qt_start_date): S.
	 * @param array  $water_rows_by_date  The water's rows, Y-m-d => rows.
	 * @param float  $level               The first copper step's level.
	 * @param string $today               Site date.
	 * @param string $fence               The first day judged ('' = none).
	 * @return array{state: string, since: string, went_in: string, days: int, last_reading: array|null}
	 *               state ok|due_today|held|waiting; went_in = the first day on or after S with copper in;
	 *               last_reading = the latest reading on or before S {value, date}.
	 */
	public static function copper_start( array $group, array $water_rows_by_date, $level, $today, $fence = '' ) {
		$start = (string) ( $group['start'] ?? ( $group['qt_start_date'] ?? '' ) );
		$out   = array(
			'state'        => 'ok',
			'since'        => $start,
			'went_in'      => '',
			'days'         => 0,
			'last_reading' => null,
		);
		if ( ! Replay::is_date( $start ) ) {
			return $out;
		}
		ksort( $water_rows_by_date );
		foreach ( $water_rows_by_date as $date => $rows ) {
			$date = (string) $date;
			if ( strcmp( $date, $start ) <= 0 ) {
				foreach ( $rows as $row ) {
					if ( 'copper' === (string) ( $row['kind'] ?? '' ) && isset( $row['value'] ) && is_numeric( $row['value'] ) ) {
						$out['last_reading'] = array(
							'value' => (float) $row['value'],
							'date'  => $date,
						);
					}
				}
			}
			if ( '' === $out['went_in'] && strcmp( $date, $start ) >= 0 && strcmp( $date, (string) $today ) <= 0 && self::copper_in( $rows, $level ) ) {
				$out['went_in'] = $date;
			}
		}
		$out['days'] = max( 0, Courses::apart( $start, (string) $today ) );
		if ( strcmp( $start, (string) $today ) > 0 ) {
			$out['state'] = 'waiting';
		} elseif ( $out['went_in'] === $start ) {
			$out['state'] = 'ok';
		} elseif ( $start === (string) $today ) {
			$out['state'] = 'due_today';
		} elseif ( Replay::is_date( $fence ) && strcmp( $start, (string) $fence ) < 0 ) {
			$out['state'] = 'ok'; // Before the first day judged: assumed in.
		} else {
			$out['state'] = 'held';
		}
		return $out;
	}

	/* ============================================================== */
	/*  The steps a group runs now                                     */
	/* ============================================================== */

	/**
	 * A group's steps as they run now (pure): the run medications' steps
	 * taken out (their days come from the run), and — when the runs are
	 * late — the move step and every step on or after the move day later
	 * by the shift; a repeating step that runs up to the day before the
	 * move (the copper test) runs on to the day before the moved one.
	 * Nothing changes with a shift of 0 but the run steps.
	 *
	 * @param array[]  $steps       The schedule.
	 * @param string[] $course_keys The run medications (their plans fit).
	 * @param int      $shift       Days the finish moves (0 = none).
	 * @param int      $move_day    Line_Dates::move_day() (0 = no move step).
	 * @return array[]
	 */
	public static function effective_steps( array $steps, array $course_keys, $shift, $move_day ) {
		$shift    = max( 0, (int) $shift );
		$move_day = (int) $move_day;
		$out      = array();
		foreach ( $steps as $step ) {
			$run = false;
			foreach ( $course_keys as $key ) {
				if ( Courses::names_only( $step, (string) $key ) ) {
					$run = true;
					break;
				}
			}
			if ( $run ) {
				continue;
			}
			if ( $shift > 0 && $move_day > 0 && 'feed' !== (string) ( $step['kind'] ?? '' ) ) {
				$day   = (int) ( $step['day'] ?? 1 );
				$every = (int) ( $step['every'] ?? 0 );
				$until = isset( $step['until'] ) && null !== $step['until'] ? (int) $step['until'] : null;
				if ( $day >= $move_day ) {
					$step['day'] = $day + $shift;
					if ( null !== $until ) {
						$step['until'] = $until + $shift;
					}
				} elseif ( $every > 0 && null !== $until && $until >= $move_day - 1 ) {
					$step['until'] = $until + $shift;
				}
			}
			$out[] = $step;
		}
		return $out;
	}

	/**
	 * Whether a step is the move to the Clean Room (the bath and move):
	 * Past_Due owns it, it is never a missed step.
	 *
	 * @param array $step Step.
	 * @return bool
	 */
	public static function is_move_step( array $step ) {
		return 1 === preg_match( Line_Dates::MOVE_STEP, (string) ( $step['label'] ?? '' ) );
	}

	/**
	 * The schedule's first-day copper step (the one that starts the QT):
	 * a dose of copper on day 1, done once. Null when there is none.
	 *
	 * @param array[] $steps Schedule.
	 * @param string  $area  Area ('' = any).
	 * @return array|null
	 */
	public static function copper_start_step( array $steps, $area ) {
		foreach ( $steps as $step ) {
			if ( 'dose' === (string) ( $step['kind'] ?? '' ) && 1 === (int) ( $step['day'] ?? 0 ) && Protocol::applies( $step, (string) $area ) && 'copper' === Protocol::medication_key( (string) ( $step['label'] ?? '' ) ) && ! Todo::combo( (string) $step['label'] ) ) {
				return $step;
			}
		}
		return null;
	}

	/**
	 * What a water's To do asked on one day and whether it was done (pure):
	 * the same code the day's list runs (Protocol::todo(), the combos,
	 * the ticks), for one group day. Feeding is left out.
	 *
	 * @param array[] $steps Steps.
	 * @param int     $day   The group's day number that day.
	 * @param string  $area  Area.
	 * @param array[] $rows  The water's rows of that day.
	 * @param string  $date  That day.
	 * @return array<string, array> key => { label, kind, step, done }
	 */
	public static function day_items( array $steps, $day, $area, array $rows, $date ) {
		$clock = array(
			array(
				'id'       => 0,
				'species'  => '',
				'qty_live' => 1,
				'day'      => (int) $day,
			),
		);
		$by_label = array();
		foreach ( $steps as $step ) {
			$by_label[ (string) $step['label'] ] = $step;
		}
		$out = array();
		foreach ( Todo::settle_combos( Protocol::todo( $steps, $clock, $date, (string) $area, $rows ), $rows ) as $item ) {
			if ( 'feed' === (string) $item['kind'] ) {
				continue;
			}
			$key  = Protocol::tick_key( (string) $item['label'] );
			// A tick of the step ("log it now" ticks it too).
			$done = ! empty( $item['done'] ) || Todo::ticked( $key, $rows );
			if ( isset( $out[ $key ] ) ) {
				$out[ $key ]['done'] = $out[ $key ]['done'] || $done;
				continue;
			}
			$out[ $key ] = array(
				'label' => (string) $item['label'],
				'kind'  => (string) $item['kind'],
				'step'  => $by_label[ (string) $item['label'] ] ?? array(),
				'done'  => $done,
			);
		}
		return $out;
	}

	/* ============================================================== */
	/*  The whole room                                                 */
	/* ============================================================== */

	/**
	 * The site day of a stored UTC time ('' when none).
	 *
	 * @param string                    $utc UTC 'Y-m-d H:i:s'.
	 * @param \DateTimeZone|string|null $tz  Zone.
	 * @return string
	 */
	private static function site_day( $utc, $tz ) {
		return '' === (string) $utc ? '' : Replay::event_date( (string) $utc, $tz );
	}

	/**
	 * The latest of some days ('' ignored).
	 *
	 * @param string[] $days Days.
	 * @return string
	 */
	private static function latest( array $days ) {
		$out = '';
		foreach ( $days as $day ) {
			if ( Replay::is_date( $day ) && strcmp( (string) $day, $out ) > 0 ) {
				$out = (string) $day;
			}
		}
		return $out;
	}

	/**
	 * The typing day on which a group's day 1 last CHANGED (pure): the
	 * created_at of the latest record after which its QT start (or, with
	 * none of its own, its Received day) is another day than before it — a
	 * QT start or Received retyped to another day, an answer that moves the
	 * QT start, or the undo of one. A record that leaves day 1 where it was
	 * (a later bag, a Received or QT start retyped to the same day, a move)
	 * never counts, and neither does the first record (first_known() is
	 * that day). '' when day 1 never changed.
	 *
	 * Day 1 changed is new plan for that group alone: the days before it
	 * were shown on other day numbers (or not at all, while it was held),
	 * so nothing due before it is LISTED (the alert line). The walk never
	 * sees it.
	 *
	 * @param array                     $stay     The stay row (Replay::state()'s fallbacks).
	 * @param array[]                   $events   The group's events.
	 * @param string                    $today    Site date.
	 * @param \DateTimeZone|string|null $tz       Zone.
	 * @param int                       $qt_fence Replay::state()'s qt_start_fence.
	 * @return string
	 */
	public static function day_one_changed( array $stay, array $events, $today, $tz = null, $qt_fence = 0 ) {
		$tz = null === $tz ? Clean_Room::timezone() : $tz;
		usort(
			$events,
			static function ( $a, $b ) {
				return (int) ( $a['id'] ?? 0 ) - (int) ( $b['id'] ?? 0 );
			}
		);
		$opts = array(
			'tz'             => $tz,
			'qt_start_fence' => (int) $qt_fence,
		);
		$seen = array();
		$was  = null;
		$out  = '';
		foreach ( $events as $event ) {
			$seen[] = $event;
			$type   = (string) ( $event['type'] ?? '' );
			$note   = (string) ( $event['note'] ?? '' );
			if ( 'arrival' !== $type && ! ( 'note' === $type && ( 0 === strpos( $note, Replay::NOTE_CHECKIN ) || 0 === strpos( $note, Replay::NOTE_QT_START ) || 0 === strpos( $note, Replay::NOTE_UNDO ) ) ) ) {
				continue; // Nothing else moves day 1.
			}
			$now = (string) Replay::state( $stay, $seen, (string) $today, $opts )['qt_start_date'];
			if ( null !== $was && $now !== $was ) {
				$out = self::latest( array( $out, self::site_day( (string) ( $event['created_at'] ?? '' ), $tz ) ) );
			}
			$was = $now;
		}
		return $out;
	}

	/**
	 * The day a group was FIRST entered (pure): the typing day (created_at)
	 * of its earliest record — never a later bag, a split, a retyped
	 * Received or QT start. A group split off another counts from the
	 * other's first record when those events are given ($parents: stay id
	 * => events). '' when nothing says.
	 *
	 * @param array[]                   $events  The group's events.
	 * @param \DateTimeZone|string|null $tz      Zone.
	 * @param array                     $parents Stay id => events of the groups it may be split off.
	 * @return string
	 */
	public static function first_known( array $events, $tz = null, array $parents = array() ) {
		$tz     = null === $tz ? Clean_Room::timezone() : $tz;
		$parent = Replay::split_from( $events );
		if ( $parent > 0 && ! empty( $parents[ $parent ] ) ) {
			$events = array_merge( $events, (array) $parents[ $parent ] );
		}
		$out = '';
		foreach ( $events as $event ) {
			$day = self::site_day( (string) ( $event['created_at'] ?? '' ), $tz );
			if ( Replay::is_date( $day ) && ( '' === $out || strcmp( $day, $out ) < 0 ) ) {
				$out = $day;
			}
		}
		return $out;
	}

	/**
	 * Every live answer (pure): for one (water, subject, due) the newest
	 * answer row wins; an "off" row takes one answer back.
	 *
	 * @param array[]                   $rows  Log rows (id, note, logged_at, created_at).
	 * @param string                    $today Site date.
	 * @param \DateTimeZone|string|null $tz    Zone.
	 * @return array{live: array<string, array>, lately: array[]} live: "water|subject|due" => answer; lately: the answers of the last ANSWERED_DAYS days, newest first.
	 */
	public static function answers( array $rows, $today, $tz = null ) {
		$tz    = null === $tz ? Clean_Room::timezone() : $tz;
		$found = array();
		$back  = array();
		foreach ( $rows as $row ) {
			$marker = self::parse( (string) ( $row['note'] ?? '' ) );
			if ( null === $marker ) {
				continue;
			}
			if ( 'off' === $marker['verb'] ) {
				$back[ $marker['of'] ] = true;
				continue;
			}
			$found[] = array_merge(
				$marker,
				array(
					'id'         => (int) ( $row['id'] ?? 0 ),
					'text'       => self::strip( (string) ( $row['note'] ?? '' ) ),
					'created_at' => (string) ( $row['created_at'] ?? '' ),
					'day'        => self::site_day( (string) ( $row['created_at'] ?? '' ), $tz ),
					'water_row'  => $row,
				)
			);
		}
		usort(
			$found,
			static function ( $a, $b ) {
				return $a['id'] - $b['id'];
			}
		);
		$live   = array();
		$facts  = array();
		$lately = array();
		$from   = Replay::add_days( (string) $today, 1 - self::ANSWERED_DAYS );
		foreach ( $found as $answer ) {
			if ( isset( $back[ $answer['id'] ] ) ) {
				continue;
			}
			unset( $answer['water_row'] );
			$live[ $answer['water'] . '|' . $answer['subject'] . '|' . $answer['due'] ] = $answer;
			if ( 'late' !== $answer['verb'] ) {
				foreach ( self::members( (string) $answer['extra'], (string) $answer['due'] ) as $member => $due ) {
					$facts[ $member . '|' . $answer['subject'] . '|' . $due ] = $answer;
				}
			}
			$day = (string) $answer['day'];
			if ( '' !== $day && strcmp( $day, $from ) >= 0 ) {
				$lately[] = $answer;
			}
		}
		return array(
			'live'   => $live,
			'facts'  => $facts,
			'lately' => array_reverse( $lately ),
		);
	}

	/**
	 * The groups an answer is stored for (pure): its marker's extra —
	 * "345,346" (each on the answer's due day) or "345@2026-12-06,s12@…"
	 * (each on its own) — as member => due. A member is a stay id, or
	 * 's<setup id>' for a temporary tank on its own clock.
	 *
	 * @param string $extra The marker's extra.
	 * @param string $due   The marker's due day.
	 * @return array<string, string>
	 */
	public static function members( $extra, $due ) { // (Since 0.46.42 also 'o<fish order>b<building id>': its fish not checked in yet, Early_Qt::member().)
		$out = array();
		foreach ( explode( ',', (string) $extra ) as $part ) {
			$part = trim( $part );
			$day  = (string) $due;
			if ( false !== strpos( $part, '@' ) ) {
				list( $part, $day ) = explode( '@', $part, 2 );
			}
			if ( ( ctype_digit( $part ) && (int) $part > 0 ) || ( 's' === substr( $part, 0, 1 ) && ctype_digit( substr( $part, 1 ) ) && strlen( $part ) > 1 ) || 1 === preg_match( '/^o[1-9][0-9]*[bs][1-9][0-9]*$/', $part ) ) {
				if ( Replay::is_date( $day ) ) {
					$out[ $part ] = $day;
				}
			}
		}
		return $out;
	}

	/**
	 * The extra of a marker for the groups of a line (pure): "345,346"
	 * when all share the due day, else "345@2026-12-06,346@…".
	 *
	 * @param array<string, string> $members member => due.
	 * @param string                $due     The line's due day.
	 * @return string
	 */
	public static function members_extra( array $members, $due ) {
		$parts = array();
		$same  = true;
		foreach ( $members as $member => $day ) {
			$same = $same && (string) $day === (string) $due;
		}
		foreach ( $members as $member => $day ) {
			$parts[] = $same ? (string) $member : $member . '@' . $day;
		}
		return implode( ',', $parts );
	}

	/**
	 * The water of a log row: its building's water, or its slot's setup.
	 *
	 * @param array $row   Log row (tank_id, building_id, setup_id).
	 * @param array $by_id Tanks by id.
	 * @return string
	 */
	public static function row_water( array $row, array $by_id ) {
		$tank = (int) ( $row['tank_id'] ?? 0 );
		if ( $tank > 0 ) {
			if ( ! isset( $by_id[ $tank ] ) ) {
				return '';
			}
			return self::water_key( $by_id[ $tank ], (int) ( $row['setup_id'] ?? 0 ) );
		}
		$building = (int) ( $row['building_id'] ?? 0 );
		return $building > 0 ? 'b' . $building : '';
	}

	/**
	 * The waters as they are now (pure): each building that is not a
	 * temporary tank's own water (its schedule: Protocol::steps_for()), and
	 * each slot with a setup (its own steps and day 1) — no groups yet.
	 *
	 * @param array[] $buildings Store::buildings().
	 * @param array[] $tanks     Tanks (slots with their setup).
	 * @param array   $protocols Settings::protocols().
	 * @return array<string, array> key => { key, type, label, quarantine, area, steps, template, runs_default, start, setup, groups }
	 */
	public static function waters_now( array $buildings, array $tanks, array $protocols ) {
		$waters = array();
		foreach ( Layout::sort_buildings( $buildings ) as $building ) {
			if ( Layout::is_own_water( $building ) ) {
				continue;
			}
			$waters[ 'b' . (int) $building['id'] ] = array(
				'key'          => 'b' . (int) $building['id'],
				'type'         => 'system',
				'label'        => Layout::building_label( $building ),
				'quarantine'   => 'spa' === (string) ( $building['area'] ?? '' ),
				'area'         => (string) ( $building['area'] ?? '' ),
				'steps'        => Protocol::steps_for( $building, $protocols ),
				'template'     => Protocol::template_for( $building, $protocols ),
				'runs_default' => '' === Protocol::template_name( $building['schedule'] ?? '' ) || ! isset( $protocols['templates'][ Protocol::template_name( $building['schedule'] ?? '' ) ] ),
				'start'        => '',
				'setup'        => null,
				'groups'       => array(),
			);
		}
		$slots = array();
		foreach ( $tanks as $tank ) {
			if ( is_array( $tank ) && Layout::is_slot( $tank ) && ! empty( $tank['setup'] ) && is_array( $tank['setup'] ) && ! empty( $tank['setup']['id'] ) ) {
				$slots[ (int) $tank['number'] ] = $tank;
			}
		}
		ksort( $slots );
		foreach ( $slots as $tank ) {
			$setup          = (array) $tank['setup'];
			$name           = trim( (string) ( $setup['name'] ?? '' ) );
			$key            = 's' . (int) $setup['id'];
			$waters[ $key ] = array(
				'key'          => $key,
				'type'         => 'temp',
				'label'        => Layout::tank_label( $tank ) . ( '' !== $name ? ' · ' . $name : '' ),
				'quarantine'   => Temp_Tanks::KIND_QUARANTINE === Temp_Tanks::kind( $setup['kind'] ?? '' ),
				'area'         => '',
				'steps'        => (array) ( $setup['steps'] ?? array() ),
				'template'     => '',
				'runs_default' => false,
				'start'        => (string) ( $setup['start_date'] ?? '' ),
				'setup'        => $setup,
				'groups'       => array(),
			);
		}
		return $waters;
	}

	/**
	 * Missed steps, runs and finish shifts of the whole room (pure; the
	 * one function every screen reads, through for_request()).
	 *
	 * @param array $in {
	 *   buildings: array[] (Store::buildings()), tanks: array[] (room tanks: occupants, setup),
	 *   protocols: array (Settings::protocols()), settings: array (copper_floor), option: array
	 *   (normalize_option()), logs: array[] (Store::logs_since()), events: array[]
	 *   (Store::clock_events()), today: string, tz: zone (optional), qt_start_fence: int (optional,
	 *   Replay::state()'s; read from its option when not given), early: array[] (Early_Qt::stand_ins():
	 *   fish not checked in yet whose QT runs, 0.46.42; an id below 0)
	 * }
	 * @return array{waters: array, items: array[], steps: array, shift: array, course_lines: array, count: int, answered: array[], finished: array} finished: stay id => the day it finished (judged for nothing more).
	 */
	public static function room( array $in ) {
		$today     = (string) ( $in['today'] ?? '' );
		$tz        = isset( $in['tz'] ) ? $in['tz'] : Clean_Room::timezone();
		$option    = self::normalize_option( $in['option'] ?? null );
		$protocols = (array) ( $in['protocols'] ?? array() );
		$settings  = (array) ( $in['settings'] ?? array() );
		$floor     = (float) ( $settings['copper_floor'] ?? 2.25 );
		$out       = array(
			'waters'       => array(),
			'items'        => array(),
			'steps'        => array(),
			'shift'        => array(),
			'shift_why'    => array(),
			'moves'        => array(),
			'course_lines' => array(),
			'count'        => 0,
			'answered'     => array(),
			'todo_steps'   => array(),
			'held'         => array(),
			'extras'       => array(),
			'finished'     => array(),
			'not_checked'  => array(),
			'not_checked_lines' => array(),
		);
		if ( ! Replay::is_date( $today ) ) {
			return $out;
		}
		$look_back = Replay::add_days( $today, -self::LOOK_BACK );
		// Replay::state()'s fence (old "qt_start:" notes are plain notes), for day_one_changed(): every screen the same.
		$qt_fence = isset( $in['qt_start_fence'] ) ? (int) $in['qt_start_fence'] : ( function_exists( 'get_option' ) ? (int) get_option( Store::QT_START_FENCE_OPTION, 0 ) : 0 );

		$buildings = array();
		foreach ( (array) ( $in['buildings'] ?? array() ) as $building ) {
			$buildings[ (int) $building['id'] ] = $building;
		}
		$by_id = array();
		foreach ( (array) ( $in['tanks'] ?? array() ) as $tank ) {
			$by_id[ (int) $tank['id'] ] = $tank;
		}

		// The waters, and the groups in each today; the plan log with the schedules as they are now (a water gone — a
		// temporary tank taken down — is still known from the log, for the days a group stood in it).
		$waters = self::waters_now( array_values( $buildings ), array_values( $by_id ), $protocols );
		$now    = array();
		foreach ( $waters as $key => $water ) {
			$now[ $key ]            = self::plan_body( $water, $option ) + array(
				'label' => (string) $water['label'],
				'type'  => (string) $water['type'],
			);
			$waters[ $key ]['sig'] = $now[ $key ]['sig'];
		}
		$stored = $option;
		$option = self::with_plans( $option, $now, $today );
		foreach ( (array) $option['plans'] as $key => $plan ) {
			if ( isset( $waters[ $key ] ) ) {
				continue;
			}
			$last           = $plan['log'][ count( $plan['log'] ) - 1 ];
			$body           = (array) $option['bodies'][ $last[1] ];
			$waters[ $key ] = array(
				'key'          => (string) $key,
				'type'         => (string) $plan['type'],
				'label'        => (string) $plan['label'],
				'quarantine'   => ! empty( $body['quarantine'] ),
				'area'         => (string) $body['area'],
				'steps'        => (array) $body['steps'],
				'template'     => '',
				'runs_default' => false,
				'start'        => (string) $body['start'],
				'setup'        => null,
				'groups'       => array(),
				'sig'          => (string) $last[1],
				'gone'         => true,
			);
		}
		// The rows: by water and day; the answers; the doses by medication.
		$pools     = array();
		$med_doses = array();
		foreach ( (array) ( $in['logs'] ?? array() ) as $row ) {
			$water = self::row_water( $row, $by_id );
			$day   = self::site_day( (string) ( $row['logged_at'] ?? '' ), $tz );
			if ( '' === $water || '' === $day || self::is_tank( $water ) ) {
				continue; // A temporary tank's rows are never read (0.46.39 checks fish in Spa buildings only).
			}
			// The day it was entered ('' = not known): a row entered after its day was not there for the To do of the
			// days between (start_check()).
			$row['entered_day']        = '' !== (string) ( $row['created_at'] ?? '' ) ? self::site_day( (string) $row['created_at'], $tz ) : '';
			$pools[ $water ][ $day ][] = $row;
			if ( 'dose' === (string) ( $row['kind'] ?? '' ) ) {
				$med = Protocol::medication_key( (string) ( $row['note'] ?? '' ) );
				if ( null !== $med ) {
					// The day it was entered too ('' = not known): an entry made on or after the install day was not in the
					// log that day (assume_line()).
					$med_doses[ $med ][] = array( $day, $water, '' !== (string) ( $row['created_at'] ?? '' ) ? self::site_day( (string) $row['created_at'], $tz ) : '' );
				}
			}
		}
		$answers         = self::answers( (array) ( $in['logs'] ?? array() ), $today, $tz );
		$out['answered'] = $answers['lately'];
		$events_by_stay  = array();
		// Groups whose QT ran before their check-in (0.46.42): known since their fish order's record says, not since the check-in.
		list( $events, $early_notes ) = Early_Qt::known_events( (array) ( $in['events'] ?? array() ) );
		foreach ( $events as $event ) {
			$events_by_stay[ (int) ( $event['stay_id'] ?? 0 ) ][] = $event;
		}

		// The groups in quarantine water today — only the judged ones (judged(): the gate). A group that is or was in a
		// temporary tank during its quarantine, and a past order, read exactly as before 0.46.39; the first kind is
		// named in the Not checked list while its quarantine runs.
		$ctx  = Line_Dates_Shop::plan_ctx( $protocols, array_values( $by_id ), array_values( $buildings ) );
		$open = array(); // [ stay, water now, stay_line(), tank id ] of every open group in a water
		foreach ( $by_id as $tank ) {
			$key = Layout::is_slot( $tank ) ? ( ! empty( $tank['setup']['id'] ) ? 's' . (int) $tank['setup']['id'] : '' ) : 'b' . (int) ( $tank['building_id'] ?? 0 );
			if ( ! isset( $waters[ $key ] ) || ! empty( $waters[ $key ]['gone'] ) ) {
				continue;
			}
			foreach ( (array) ( $tank['occupants'] ?? array() ) as $stay ) {
				if ( (int) ( $stay['qty_live'] ?? 0 ) <= 0 || 'in_qt' !== (string) ( $stay['status'] ?? 'in_qt' ) ) {
					continue;
				}
				$stay['tank_number'] = (int) ( $tank['number'] ?? 0 );
				if ( isset( $early_notes[ (int) $stay['id'] ] ) ) {
					$note             = $early_notes[ (int) $stay['id'] ];
					$stay['aliases']  = array( $note['member'] );
					$stay['known_on'] = $note['known'];
				}
				$open[]              = array( $stay, $key, self::stay_line( $stay, $key, $events_by_stay, $by_id, $today, $tz ), (int) $tank['id'] );
			}
		}
		// The fish not checked in yet whose QT runs (0.46.42), as the groups they will be.
		foreach ( (array) ( $in['early'] ?? array() ) as $stay ) {
			$key = (string) $stay['water'];
			if ( isset( $waters[ $key ] ) && empty( $waters[ $key ]['gone'] ) && 'in_qt' === (string) $stay['status'] ) {
				$stay['known_on'] = $stay['known'];
				$open[]           = array( $stay, $key, self::stay_line( $stay, $key, array(), $by_id, $today, $tz ), (int) $stay['tank_id'] );
			}
		}
		// Every group, also one out of quarantine or closed since (in 'others'): [ start, timeline, alive on a day ].
		$others = array();
		$alive  = static function ( array $stay ) use ( $events_by_stay, $tz ) {
			return static function ( $day ) use ( $stay, $events_by_stay, $tz ) {
				$events = array();
				foreach ( $events_by_stay[ (int) ( $stay['id'] ?? 0 ) ] ?? array() as $event ) {
					if ( strcmp( Replay::event_day( $event, $tz ), (string) $day ) <= 0 ) {
						$events[] = $event;
					}
				}
				// No event at all: as the row has it (fish in it, not closed).
				return $events ? (int) Replay::state( array( 'checkin_date' => $stay['checkin_date'] ?? null ), $events, (string) $day, array( 'tz' => $tz ) )['qty_live'] > 0 : (int) ( $stay['qty_live'] ?? 1 ) > 0;
			};
		};
		// (A group whose check-in was taken back is its fish order's fish, not checked in yet, again: never one more quarantine beside them, 0.46.42.)
		$same = array_flip( array_merge( array(), ...array_map( static function ( $one ) { return array_map( 'intval', (array) ( $one['aliases'] ?? array() ) ); }, array_values( (array) ( $in['early'] ?? array() ) ) ) ) );
		foreach ( (array) ( $in['others'] ?? array() ) as $stay ) {
			if ( isset( $same[ (int) ( $stay['id'] ?? 0 ) ] ) ) {
				continue;
			}
			$events = array();
			foreach ( $events_by_stay[ (int) ( $stay['id'] ?? 0 ) ] ?? array() as $event ) {
				if ( strcmp( Replay::event_day( $event, $tz ), $today ) <= 0 ) {
					$events[] = $event;
				}
			}
			$line                                 = self::timeline( $stay, $events, array_values( $by_id ), $tz );
			$others[ (int) ( $stay['id'] ?? 0 ) ] = array( self::start_of( $stay ), $line, $alive( $stay ), self::first_known( $events_by_stay[ (int) ( $stay['id'] ?? 0 ) ] ?? array(), $tz, $events_by_stay ), array( (string) ( $stay['batch_order_ref'] ?? '' ), (string) ( $stay['species'] ?? '' ) ) );
		}
		foreach ( $open as $one ) {
			$others[ (int) $one[0]['id'] ] = array( self::start_of( $one[0] ), $one[2], $alive( $one[0] ), ! empty( $one[0]['early'] ) ? (string) $one[0]['first'] : self::first_known( $events_by_stay[ (int) $one[0]['id'] ] ?? array(), $tz, $events_by_stay ), array( (string) ( $one[0]['batch_order_ref'] ?? '' ), (string) ( $one[0]['species'] ?? '' ) ) );
		}
		$apart = array(); // the open groups not judged for a move or a running quarantine: their QT start keeps the plan log
		foreach ( $open as $one ) {
			list( $stay, $key, $line ) = $one;
			$why = self::judged( $stay, $line, $today, $option, $waters, $others );
			if ( 'moved' === $why || 'join' === $why ) {
				$apart[] = $stay;
			}
			if ( '' === $why ) {
				$waters[ $key ]['groups'][] = $stay;
				continue;
			}
			$planned = (string) Line_Dates_Shop::plan_for( $ctx, $stay, (int) $one[3] ); // 0.46.38's own day.
			if ( 'past' !== $why && ! empty( $waters[ $key ]['quarantine'] ) && ( '' === $planned || strcmp( $today, $planned ) <= 0 ) ) {
				$out['not_checked'][] = self::not_checked_entry( $stay, $line, $key, $waters, $today, $why, $others, $option );
			}
		}

		$out['not_checked_lines'] = self::not_checked_lines( array( 'not_checked' => $out['not_checked'] ) ); // One line per fish order and reason (0.46.39.1).

		$clocks  = array();
		$reaches = array();
		foreach ( $waters as $key => $water ) {
			if ( ! $water['quarantine'] || ! $water['groups'] ) {
				continue;
			}
			$result = self::water( $water, $waters, $pools, $med_doses, $events_by_stay, $by_id, $answers, $option, $today, $look_back, $floor, $tz, $qt_fence );
			foreach ( $result['clocks'] as $clock ) {
				$clocks[] = $clock;
			}
			foreach ( $result['reach'] as $one ) {
				$reaches[] = $one;
			}
			unset( $result['clocks'], $result['reach'] );
			foreach ( $result['steps'] as $stay_id => $steps ) {
				$out['steps'][ $stay_id ] = $steps;
			}
			foreach ( $result['shift'] as $stay_id => $days ) {
				$out['shift'][ $stay_id ] = $days;
			}
			foreach ( $result['shift_why'] as $stay_id => $words ) {
				$out['shift_why'][ $stay_id ] = $words;
			}
			foreach ( $result['todo_steps'] as $stay_id => $steps ) {
				$out['todo_steps'][ $stay_id ] = $steps;
			}
			foreach ( $result['held'] as $stay_id ) {
				$out['held'][] = (int) $stay_id;
			}
			foreach ( $result['extras'] as $extra ) {
				$out['extras'][] = $extra;
			}
			foreach ( $result['moves'] as $stay_id => $move ) {
				$out['moves'][ $stay_id ] = $move;
			}
			foreach ( $result['finished'] as $stay_id => $day ) {
				$out['finished'][ $stay_id ] = $day;
			}
			unset( $result['steps'], $result['shift'], $result['shift_why'], $result['todo_steps'], $result['extras'], $result['moves'], $result['finished'] );
			$out['waters'][ $key ] = $result;
		}
		// The one-day steps: facts about a water and a day, listed where their groups are now.
		$listed = self::step_lines( $clocks, $waters, $pools, $answers['live'], $option, $today, $look_back, $floor );
		foreach ( $out['waters'] as $key => $result ) {
			$out['waters'][ $key ]['missed'] = array_merge( $result['missed'], $listed[ $key ] ?? array() );
			foreach ( $out['waters'][ $key ]['missed'] as $item ) {
				$out['items'][] = $item;
			}
		}
		$out['count'] = count( $out['items'] );
		// The plan log, pruned to what an open group can still reach: the earliest QT start or Received of the open
		// groups in quarantine water (a QT start still to come too: an Undo may bring it back) or a temporary tank's
		// day 1, three days before, never later than the look-back, never more than the read floor; the waters the
		// groups judged stood in. Nothing open: nothing is pruned.
		$reach = '';
		$keep  = array();
		foreach ( $reaches as $one ) {
			foreach ( $one[1] as $water ) {
				$keep[ (string) $water ] = true;
			}
		}
		foreach ( $waters as $water ) {
			$days = array( (string) $water['start'] );
			foreach ( $water['groups'] as $stay ) {
				$days[] = (string) ( $stay['qt_start_date'] ?? '' );
				$days[] = (string) ( $stay['checkin_date'] ?? '' );
			}
			foreach ( $water['groups'] ? $days : array() as $day ) {
				$reach = Replay::is_date( $day ) && ( '' === $reach || strcmp( $day, $reach ) < 0 ) ? $day : $reach;
			}
		}
		// A group moved or come into a running quarantine: whether it did is read from the schedule its water had the
		// day before its QT start (joiner()) — kept while it is open, so the answer never changes with the pruning.
		foreach ( $apart as $stay ) {
			$day   = self::start_of( $stay );
			$reach = Replay::is_date( $day ) && ( '' === $reach || strcmp( $day, $reach ) < 0 ) ? $day : $reach;
		}
		// The install day's plan, while a group that was open then is still open (judged or not: a past order is judged
		// for nothing on the schedule its water had that morning — ROUND-5 B6).
		foreach ( $open as $one ) {
			$day = self::start_of( $one[0] );
			if ( Replay::is_date( $option['since'] ) && Replay::is_date( $day ) && strcmp( $day, (string) $option['since'] ) < 0 ) {
				$eve   = Replay::add_days( (string) $option['since'], -1 );
				$reach = '' === $reach || strcmp( $eve, $reach ) < 0 ? $eve : $reach;
				foreach ( $one[2] as $entry ) {
					$keep[ (string) $entry[1] ] = true;
				}
			}
		}
		$reach                = Replay::is_date( $reach ) ? self::latest( array( '0000-01-01', Replay::add_days( $reach, -3 ) ) ) : '';
		$reach                = '' !== $reach && strcmp( $reach, $look_back ) > 0 ? $look_back : $reach;
		$reach                = '' !== $reach && strcmp( $reach, Replay::add_days( $today, -self::READ_FLOOR ) ) < 0 ? Replay::add_days( $today, -self::READ_FLOOR ) : $reach;
		$option               = self::with_plans( $option, $now, $today, $reach, array_keys( $keep ) );
		$out['option']        = array(
			'since'  => (string) $option['since'],
			'plans'  => $option['plans'],
			'bodies' => $option['bodies'],
			// What it was worked out from (keep_plans() works it out again on the option as stored by then).
			'from'   => array( $now, $today, $reach, array_keys( $keep ), $stored['plans'] ),
		);
		$out['plans_changed'] = $option['plans'] !== $stored['plans'] || $option['bodies'] !== $stored['bodies'];
		return $out;
	}

	/**
	 * room() for a screen that does not build the whole room (the Dose
	 * sheet, Past_Due on the group screens): the tanks, the open groups and
	 * the two missed reads (Store::missed_history(); nothing at all when no
	 * group is in quarantine). The same answer the room gives.
	 *
	 * @param object     $store     Store (or the tests' fake): tanks(), buildings(), open_stays(), logs_since(), clock_events().
	 * @param string     $today     Site date.
	 * @param array|null $settings  Settings (null = read).
	 * @param array|null $protocols Settings::protocols() (null = read).
	 * @return array room(), or an empty room when nothing is in quarantine.
	 */
	public static function for_request( $store, $today, $settings = null, $protocols = null ) {
		$read = self::request( $store, $today, $settings, $protocols );
		return $read['room'];
	}

	/**
	 * What for_request() read and worked out, kept for the rest of the
	 * request (one entry): the desk's dose lines and the Dose sheet ask for
	 * it once per block or line, and read the room's history once. Kept
	 * while the store has written nothing since (missed_generation()) and
	 * the option, settings and schedules are the same; a store without
	 * missed_generation() is read every time. An answer never uses it
	 * (answer() reads fresh).
	 *
	 * @var array<string, array>
	 */
	private static $memo = array();

	/**
	 * read(), once per request (see $memo): room, logs, tanks (with their
	 * occupants), stays (every open group, as open_stays() gave them; null
	 * when nothing was read).
	 *
	 * @param object     $store     Store.
	 * @param string     $today     Site date.
	 * @param array|null $settings  Settings (null = read).
	 * @param array|null $protocols Settings::protocols() (null = read).
	 * @return array{room: array, logs: array[], tanks: array[], stays: array[]|null, early: array[]} early: Early_Qt::stand_ins() (0.46.42).
	 */
	public static function request( $store, $today, $settings = null, $protocols = null ) {
		if ( ! is_object( $store ) || ! method_exists( $store, 'missed_generation' ) || ! empty( $store->missed_off ) ) {
			return self::read( $store, $today, $settings, $protocols );
		}
		$settings  = is_array( $settings ) ? $settings : Settings::get();
		$protocols = is_array( $protocols ) && isset( $protocols['templates'] ) ? $protocols : Settings::protocols();
		$key       = spl_object_hash( $store ) . '|' . (string) $today . '|' . (string) $store->missed_generation() . '|' . md5( serialize( array( $settings, $protocols, get_option( self::OPTION, null ), get_option( Store::QT_START_FENCE_OPTION, 0 ), Early_Qt::stamp( $store ) ) ) );
		if ( ! isset( self::$memo[ $key ] ) ) {
			self::$memo = array( $key => self::read( $store, $today, $settings, $protocols ) );
		}
		return self::$memo[ $key ];
	}

	/**
	 * for_request() with what it read: room, logs (the rows the room was worked out from), tanks, stays.
	 *
	 * @param object     $store     Store.
	 * @param string     $today     Site date.
	 * @param array|null $settings  Settings.
	 * @param array|null $protocols Protocols.
	 * @return array{room: array, logs: array[], tanks: array[], stays: array[]|null, early: array[]} early: Early_Qt::stand_ins() (0.46.42).
	 */
	private static function read( $store, $today, $settings = null, $protocols = null ) {
		$empty = array(
			'room'  => self::room( array() ),
			'logs'  => array(),
			'tanks' => array(),
			'stays' => null,
			'early' => array(),
		);
		if ( ! Replay::is_date( $today ) || ! is_object( $store ) || ! method_exists( $store, 'open_stays' ) || ! empty( $store->missed_off ) ) {
			return $empty; // missed_off: the tests' fake store reading as before 0.46.39.
		}
		$settings  = is_array( $settings ) ? $settings : Settings::get();
		$protocols = is_array( $protocols ) && isset( $protocols['templates'] ) ? $protocols : Settings::protocols();
		$tanks     = (array) $store->tanks();
		$stays     = (array) $store->open_stays( array(), (string) $today, $settings );
		$history   = Store::missed_history( $store, (string) $today, $stays, $tanks );
		if ( ! $history ) {
			$empty['tanks'] = $tanks;
			$empty['stays'] = $stays;
			return $empty;
		}
		$by_tank = array();
		foreach ( $stays as $stay ) {
			$by_tank[ (int) ( $stay['tank_id'] ?? 0 ) ][] = $stay;
		}
		foreach ( $tanks as $at => $tank ) {
			$tanks[ $at ]['occupants'] = $by_tank[ (int) ( $tank['id'] ?? 0 ) ] ?? array();
		}
		$room = self::room(
			array(
				'buildings' => (array) $store->buildings(),
				'tanks'     => $tanks,
				'protocols' => $protocols,
				'settings'  => $settings,
				'option'    => (array) ( $history['option'] ?? array() ),
				'logs'      => (array) ( $history['logs'] ?? array() ),
				'events'    => (array) ( $history['events'] ?? array() ),
				'others'    => (array) ( $history['others'] ?? array() ),
				'early'     => (array) ( $history['early'] ?? array() ),
				'today'     => (string) $today,
			)
		);
		self::keep_plans( $room ); // A schedule changed with no save of ours: logged the day it is first read.
		unset( $room['option'], $room['plans_changed'] ); // Not for the screens.
		return array(
			'room'  => $room,
			'logs'  => (array) ( $history['logs'] ?? array() ),
			'tanks' => $tanks,
			'stays' => $stays,
			'early' => (array) ( $history['early'] ?? array() ),
		);
	}

	/**
	 * Each group's finish shift for a screen without the room: stay id =>
	 * days (empty when nothing is late, or should the read fail).
	 *
	 * @param object $store Store.
	 * @param string $today Site date.
	 * @return array<int, int>
	 */
	public static function shifts_for_request( $store, $today ) {
		return self::moves_for_request( $store, $today )['shift'];
	}

	/**
	 * Each group's finish shift and why, for a screen without the room
	 * (Past_Due::annotate_from_store()): shift (stay id => days) and why
	 * (stay id => "the Metronidazole run started over"); both empty when
	 * nothing is late, or should the read fail; held (the stay ids whose
	 * QT has not started: no Clean Room move is due for them).
	 *
	 * @param object $store Store.
	 * @param string $today Site date.
	 * @return array{shift: array<int, int>, why: array<int, string>, held: int[]}
	 */
	public static function moves_for_request( $store, $today ) {
		try {
			$room = self::for_request( $store, $today );
			return array(
				'shift' => (array) $room['shift'],
				'why'   => (array) ( $room['shift_why'] ?? array() ),
				'held'  => array_map( 'intval', (array) ( $room['held'] ?? array() ) ),
			);
		} catch ( \Throwable $e ) {
			return array(
				'shift' => array(),
				'why'   => array(),
				'held'  => array(),
			);
		}
	}

	/**
	 * Why a run moved the finish, in words (pure): "the first
	 * Metronidazole dose is not logged yet", "the Metronidazole run started
	 * over", "the Metronidazole run is broken" (not dosed again yet), "a
	 * Metronidazole dose was late" when one really was, else "the
	 * Metronidazole run began on 12-08-26" (it began later than planned:
	 * the fish came into this water, or this schedule came in force).
	 *
	 * @param string $med  Medication key.
	 * @param array  $walk Courses::run().
	 * @return string
	 */
	public static function moved_why( $med, array $walk ) {
		$name = Protocol::medication_label( (string) $med );
		$name = '' !== $name ? $name : (string) $med;
		if ( '' === (string) ( $walk['last'] ?? '' ) ) {
			/* translators: %s: medication */
			return sprintf( __( 'the first %s dose is not logged yet', 'fishotel-misc-plugin' ), $name );
		}
		if ( (int) ( $walk['run_no'] ?? 1 ) > 1 ) {
			/* translators: %s: medication */
			return sprintf( __( 'the %s run started over', 'fishotel-misc-plugin' ), $name );
		}
		if ( 'broken' === (string) ( $walk['state'] ?? '' ) ) {
			/* translators: %s: medication */
			return sprintf( __( 'the %s run is broken', 'fishotel-misc-plugin' ), $name );
		}
		// "Late" only when a dose really came late: more days after the one before than the rule's days between
		// doses, or a first dose logged after the day it was due (its own, its stint's, or the water's it joined).
		$counted = (array) ( $walk['counted'] ?? array() );
		$first   = $counted ? $counted[0] : null;
		// Its first due day: the later of its own and the day it was first asked (a water's days it joined, the day
		// after its schedule changed — open_day()).
		$due     = self::latest( array( (string) ( $walk['first'] ?? '' ), (string) ( $walk['join'] ?? '' ) ) );
		$due     = '' !== $due ? $due : (string) ( $walk['first_planned'] ?? '' );
		$late    = ! empty( $walk['late'] ) || ( null !== $first && 'logged' === (string) $first['how'] && '' !== $due && strcmp( (string) ( $first['was'] ?? $first['date'] ), $due ) > 0 );
		$plan1 = (string) ( $walk['first_planned'] ?? '' );
		if ( ! $late && null !== $first && '' !== $plan1 && strcmp( (string) $first['date'], $plan1 ) <= 0 && in_array( (string) ( $walk['state'] ?? '' ), array( 'due', 'last_day' ), true ) && Replay::is_date( $walk['next_due'] ?? null ) ) {
			// It began on the plan's own first day: what is behind is the dose asked now.
			/* translators: 1: medication, 2: dose number, 3: date */
			return sprintf( __( '%1$s dose %2$d was due %3$s and is not logged yet', 'fishotel-misc-plugin' ), $name, (int) $walk['n'], \FisHotel\Misc\Dates::us( (string) $walk['next_due'] ) );
		}
		if ( ! $late && null !== $first ) {
			/* translators: 1: medication, 2: date */
			return sprintf( __( 'the %1$s run began on %2$s', 'fishotel-misc-plugin' ), $name, \FisHotel\Misc\Dates::us( (string) $first['date'] ) );
		}
		/* translators: %s: medication */
		return sprintf( __( 'a %s dose was late', 'fishotel-misc-plugin' ), $name );
	}

	/**
	 * The grey line a building's To do block and the phone show while a
	 * shift is in force (pure): "Bath and move to the Clean Room: now
	 * 12-17-26 (planned 12-16-26)." — one per day pair, naming its groups
	 * when the block has more than one pair; nothing on or after the new
	 * day (the To do's own bath line says it then).
	 *
	 * @param array   $moves room()['moves']: stay id => { planned, now }.
	 * @param array[] $stays The block's groups (id, tank_number, species, qty_live, batch_order_ref).
	 * @param string  $today Site date.
	 * @return string '' when nothing moved.
	 */
	public static function moved_line( array $moves, array $stays, $today ) {
		$pairs = array();
		foreach ( $stays as $stay ) {
			$move = $moves[ (int) ( $stay['id'] ?? 0 ) ] ?? null;
			if ( ! is_array( $move ) || strcmp( (string) $today, (string) $move['now'] ) >= 0 ) {
				continue;
			}
			$pairs[ $move['now'] . '|' . $move['planned'] ][] = $stay;
		}
		ksort( $pairs );
		$lines = array();
		foreach ( $pairs as $pair => $list ) {
			list( $now, $planned ) = explode( '|', $pair );
			/* translators: 1: date, 2: date */
			$line = sprintf( __( 'Bath and move to the Clean Room: now %1$s (planned %2$s).', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $now ), \FisHotel\Misc\Dates::us( $planned ) );
			if ( count( $pairs ) > 1 ) {
				$line = rtrim( $line, '.' ) . ' — ' . self::groups_text( $list ) . '.';
			}
			$lines[] = $line;
		}
		return implode( ' ', $lines );
	}

	/**
	 * The run medications whose plan fits a water's schedule (pure): a
	 * body of the plan log carries its own rules (as they were then); a
	 * water as it is now is read with the rules of the option.
	 *
	 * @param array $water  A water of room() or a plan_at() body (steps, area; runs, sig).
	 * @param array $option normalize_option().
	 * @return array med => { rule, plan }
	 */
	private static function runs_of( array $water, array $option ) {
		static $memo = array();
		if ( isset( $water['runs'] ) && is_array( $water['runs'] ) ) {
			$rules = $water['runs'];
		} else {
			$rules = array();
			foreach ( array_values( array_unique( array_merge( Courses::seeded_keys(), array_keys( (array) $option['rules'] ) ) ) ) as $med ) {
				$rule = Courses::rule( (string) $med, $option );
				if ( null !== $rule ) {
					$rules[ (string) $med ] = $rule;
				}
			}
		}
		$sig  = isset( $water['sig'] ) ? (string) $water['sig'] : md5( serialize( array( $water['steps'] ?? array(), $water['area'] ?? '' ) ) );
		$runs = array();
		foreach ( $rules as $med => $rule ) {
			$k = $sig . '|' . $med . '|' . md5( serialize( $rule ) );
			if ( ! array_key_exists( $k, $memo ) ) {
				if ( count( $memo ) > 2000 ) {
					$memo = array();
				}
				$plan       = Courses::plan( (array) ( $water['steps'] ?? array() ), (string) $med, (string) ( $water['area'] ?? '' ), $rule );
				$memo[ $k ] = null !== $plan && $plan['fits'] ? $plan : null;
			}
			if ( null !== $memo[ $k ] ) {
				$runs[ (string) $med ] = array(
					'rule' => $rule,
					'plan' => $memo[ $k ],
				);
			}
		}
		return $runs;
	}

	/**
	 * A group's stints (pure): its timeline cut again wherever the
	 * schedule of the water it stood in really changed (the plan log) — a
	 * change is a stint boundary like a move, and its day belongs to the
	 * new schedule. Each: [ from, to (the next stint's first day; '' = it
	 * stands there now), water, body (plan_at()), it ends with a change ].
	 * A day's only boundary is its last schedule (ROUND-6D D6): one it had
	 * before that is never a stint, and a day that ends on the schedule it
	 * began with is no change at all (with_plans()). A judged group stood in
	 * one water from its QT start (judged()): no water it left is ever
	 * finish-checked.
	 *
	 * @param array[] $timeline timeline().
	 * @param array   $waters   Every water (a water the log does not know: as it is now).
	 * @param array   $option   normalize_option() (plans, bodies).
	 * @param string  $today    Site date.
	 * @return array[]
	 */
	private static function stints( array $timeline, array $waters, array $option, $today ) {
		$out     = array();
		$entries = array_values( $timeline );
		foreach ( $entries as $i => $entry ) {
			$from = (string) $entry[0];
			$w    = (string) $entry[1];
			$to   = isset( $entries[ $i + 1 ] ) ? (string) $entries[ $i + 1 ][0] : '';
			if ( strcmp( $from, (string) $today ) > 0 ) {
				break;
			}
			$cuts    = array( $from );
			$log     = array_values( (array) ( $option['plans'][ $w ]['log'] ?? array() ) );
			$same    = array(); // The days that end on the schedule they began with: no change (with_plans()).
			$was     = '';
			foreach ( $log as $at => $one ) {
				if ( ! isset( $log[ $at + 1 ] ) || $log[ $at + 1 ][0] !== $one[0] ) {
					if ( '' !== $one[0] && $one[1] === $was ) {
						$same[ (string) $one[0] ] = true;
					}
					$was = (string) $one[1];
				}
			}
			foreach ( $log as $at => $one ) {
				if ( isset( $same[ (string) $one[0] ] ) ) {
					continue;
				}
				if ( '' === $one[0] || strcmp( $one[0], $from ) <= 0 || ( '' !== $to && strcmp( $one[0], $to ) > 0 ) || strcmp( $one[0], (string) $today ) > 0 ) {
					continue;
				}
				$last = ! isset( $log[ $at + 1 ] ) || $log[ $at + 1 ][0] !== $one[0];
				if ( (string) $one[0] === $to ) {
					continue; // The day it left belongs to the water it came into.
				}
				if ( $last ) {
					$cuts[] = (string) $one[0];
				}
			}
			foreach ( $cuts as $k => $cut ) {
				$body = self::plan_at( $option, $w, $cut );
				if ( null === $body ) {
					$body = isset( $waters[ $w ] ) ? array(
						'steps'      => (array) $waters[ $w ]['steps'],
						'area'       => (string) $waters[ $w ]['area'],
						'quarantine' => ! empty( $waters[ $w ]['quarantine'] ),
						'start'      => (string) $waters[ $w ]['start'],
						'sig'        => (string) ( $waters[ $w ]['sig'] ?? '' ),
					) : array(
						'steps'      => array(),
						'area'       => '',
						'quarantine' => false,
						'start'      => '',
						'sig'        => '',
					);
				}
				// The fifth part: it ends with a schedule change of the same water (not a move).
				$out[] = array( $cut, isset( $cuts[ $k + 1 ] ) ? $cuts[ $k + 1 ] : $to, $w, $body, isset( $cuts[ $k + 1 ] ) );
			}
		}
		return $out;
	}

	/**
	 * A finish shift with the runs kept from a stint before that a later
	 * dose finished (pure): each moves it to its own shift only when its
	 * last needed dose came before the day the group finishes without it
	 * — a group that reached that day had finished (finished is finished).
	 *
	 * @param int     $days   The shift without them.
	 * @param array[] $kept   [ { bump, on }, … ] (history()'s keep).
	 * @param string  $rstart The plan's day 1.
	 * @param int     $end    end_day() of the plan (0 = none).
	 * @return int
	 */
	private static function kept_bump( $days, array $kept, $rstart, $end ) {
		$days = (int) $days;
		foreach ( $kept as $k ) {
			$bump = (int) ( $k['bump'] ?? 0 );
			if ( $bump <= $days ) {
				continue;
			}
			$fin = (int) $end > 0 && Replay::is_date( $rstart ) ? Replay::add_days( (string) $rstart, (int) $end - 1 + $days ) : '';
			if ( '' === $fin || strcmp( (string) ( $k['on'] ?? '' ), $fin ) < 0 ) {
				$days = $bump;
			}
		}
		return $days;
	}

	/**
	 * The days a water was dosed with a medication (pure).
	 *
	 * @param array  $med_doses medication => [ [ day, water ], … ].
	 * @param string $med       Medication key.
	 * @param string $water     Water key.
	 * @return string[]
	 */
	private static function water_days( array $med_doses, $med, $water ) {
		$out = array();
		foreach ( $med_doses[ $med ] ?? array() as $dose ) {
			if ( (string) $dose[1] === (string) $water ) {
				$out[] = (string) $dose[0];
			}
		}
		return $out;
	}

	/**
	 * The rhythm of a water's run that a group with no dose of it yet joins
	 * (pure, the owner's rule: new fish in water already on a run): the
	 * water's next dose after its last dose before the group's stint began
	 * (that dose + the gap; not before the stint began), when the water's
	 * run still held that day and that day lies within the slack of the
	 * group's own first day. The same fact every morning after (it reads
	 * only the water's doses before the group came). Only a dose given on
	 * or after the group's own QT start is one of its quarantine: the
	 * doses of a quarantine before it (a batch that finished there) are
	 * no run it joins. '' = none.
	 *
	 * @param array    $rule  Courses::rule().
	 * @param string   $first The group's own first due day of it.
	 * @param string   $begin The day its stint began.
	 * @param string[] $days  The water's doses of it.
	 * @param string   $start The group's day 1.
	 * @return string
	 */
	private static function rhythm_join( array $rule, $first, $begin, array $days, $start ) {
		$last = '';
		foreach ( $days as $day ) {
			if ( strcmp( (string) $day, (string) $start ) >= 0 && strcmp( (string) $day, (string) $begin ) < 0 && strcmp( (string) $day, $last ) > 0 ) {
				$last = (string) $day;
			}
		}
		if ( '' === $last || strcmp( Replay::add_days( $last, (int) $rule['slack'] ), (string) $begin ) < 0 ) {
			return '';
		}
		$next = self::latest( array( Replay::add_days( $last, (int) $rule['gap'] ), (string) $begin ) );
		return Courses::apart( (string) $first, $next ) <= (int) $rule['slack'] - (int) $rule['gap'] ? $next : '';
	}

	/**
	 * The first day a To do could show a run's first dose in a stint
	 * (pure, ROUND-5 S6.5): on the day its water's schedule changed, the To
	 * do of that morning was the schedule's before; when that one did not
	 * ask this medication that day, the dose is first shown the day after.
	 * '' = the stint's own first day (the group's first day, a dose the
	 * morning asked too). A judged group stood in one water from its QT
	 * start (judged()): a stint never begins with a move.
	 *
	 * @param string $begin  The day the stint began.
	 * @param string $water  The stint's water.
	 * @param string $sig    The stint's schedule (plan log sig).
	 * @param string $med    Medication key.
	 * @param array  $option normalize_option() (the plan log).
	 * @param string $start  The group's day 1.
	 * @return string
	 */
	private static function open_day( $begin, $water, $sig, $med, array $option, $start ) {
		if ( ! Replay::is_date( $begin ) || strcmp( (string) $begin, (string) $start ) < 0 ) {
			return '';
		}
		if ( strcmp( (string) $begin, (string) $start ) <= 0 ) {
			return '';
		}
		$then = self::plan_at( $option, (string) $water, Replay::add_days( (string) $begin, -1 ) );
		if ( null === $then || (string) $then['sig'] === (string) $sig ) {
			return '';
		}
		$dn = (int) Replay::day_number( (string) $start, (string) $begin );
		foreach ( ! empty( $then['quarantine'] ) ? (array) $then['steps'] : array() as $step ) {
			if ( 'dose' === (string) ( $step['kind'] ?? '' ) && Courses::names_only( $step, (string) $med ) && Protocol::applies( $step, (string) $then['area'] ) && Protocol::is_due( $step, $dn ) ) {
				return '';
			}
		}
		return Replay::add_days( (string) $begin, 1 );
	}

	/**
	 * One group's run of one medication on one stint's plan (pure).
	 * Courses::run() on the plan's own day 1 ($start: the group's QT start),
	 * on the doses that count for the group.
	 *
	 * A stint that began after that day 1 ($from: the group came into this
	 * water, or this schedule came in force) is read so that nothing due
	 * before it is a fact about the group unless the stint before that had
	 * the run and asked it ($prev: that stint's rule, plan, day 1 and the
	 * day it ended): its run read on its own plan on $from —
	 * - done: done;
	 * - missed on a day that stint asked it (red then): the fact stands,
	 *   the run goes on here from the same doses (a first dose it never got
	 *   stays due on that stint's day);
	 * - broken on a day no water of it asked (the group stood where there
	 *   is no such run), or not begun yet, or no stint before had the run:
	 *   it starts here, on this plan's first day of it on or after $from
	 *   ($from itself when none is left), with the doses from $from on and
	 *   a real dose given no more than the gap before it (it counts);
	 * - else (still holding) one run with the doses before (the arrival
	 *   rule).
	 *
	 * @param array      $rule   Courses::rule().
	 * @param array      $plan   Courses::plan().
	 * @param string     $start  The plan's day 1.
	 * @param string     $from   The day the stint began (on or after the group's QT start).
	 * @param string[]   $doses  The doses that count for the group.
	 * @param string[]   $arrive Which of them were the first of a water it came into.
	 * @param string     $asof   The day it is read on.
	 * @param string     $assume The assumption line.
	 * @param array|null $prev   The stint before that had the run: { rule, plan, start, until } (null = none) — and
	 *                           asof: the day a stint of that water with the same run, which asked nothing of
	 *                           it, began, right before this one (that stint's run is read as of that day here too).
	 * @param string     $join   A water's rhythm to join ('' = none).
	 * @param string     $finish The (moved) finish ('' = none).
	 * @param string     $open   The first day a To do could show its first dose in this stint (open_day(); '' = any).
	 * @return array Courses::run() (+ fresh: the day it started from, first: its first due day, when it did).
	 */
	private static function stint_walk( array $rule, array $plan, $start, $from, array $doses, array $arrive, $asof, $assume, $prev = null, $join = '', $finish = '', $open = '' ) {
		$from = (string) $from;
		if ( Replay::is_date( $from ) && strcmp( $from, (string) $start ) > 0 ) {
			$fresh      = null === $prev;
			$first      = '';
			$since_prev = static function ( array $days ) use ( $prev ) {
				return array_values( array_filter( $days, static function ( $day ) use ( $prev ) {
					return null === $prev || '' === (string) ( $prev['fresh'] ?? '' ) || strcmp( (string) $day, (string) $prev['fresh'] ) >= 0;
				} ) );
			};
			if ( null !== $prev ) {
				// That stint's own run (from the day it began afresh, when it did), read on the day this one began.
				// Read on the day this stint began — or, right after a stint of this water that had the same run and asked
				// nothing of it (stint_walk() idle: no day of it left), on the day that one began: a change of the plan
				// that leaves the run as it was (the finish tick) never takes up a dose that stint did not (ROUND-6E R3).
				$on     = Replay::is_date( $prev['asof'] ?? null ) && strcmp( (string) $prev['asof'], $from ) < 0 ? (string) $prev['asof'] : $from;
				$before = static function ( array $days ) use ( $on ) {
					return array_values( array_filter( $days, static function ( $day ) use ( $on ) {
						return strcmp( (string) $day, $on ) < 0;
					} ) );
				};
				$old    = Courses::run( $prev['rule'], $prev['plan'], (string) $prev['start'], $since_prev( $before( $doses ) ), $on, $assume, (string) ( $prev['join'] ?? '' ), '', $since_prev( $before( $arrive ) ) );
				if ( in_array( $old['state'], array( 'broken', 'last_day' ), true ) ) {
					if ( strcmp( (string) $old['next_due'], (string) $prev['until'] ) >= 0 ) {
						$fresh = true; // It broke on a day no water of it asked (the day it left is the next stint's).
					} elseif ( array() === $old['counted'] ) {
						$first = (string) $old['next_due']; // Its first dose was asked there, on that day.
					}
				} elseif ( 'done' !== $old['state'] && array() === $old['counted'] ) {
					$fresh = true; // Not begun yet: it begins here.
				}
			}
			if ( $fresh ) {
				$first = '';
				foreach ( (array) $plan['days'] as $day ) {
					$on = Replay::add_days( (string) $start, (int) $day - 1 );
					if ( strcmp( $on, $from ) >= 0 ) {
						$first = $on;
						break;
					}
				}
				if ( '' === $first && ! Replay::is_date( $join ) ) {
					// Every day of it on this plan is gone: a change never asks a step on a day already gone (ROUND-4
					// P1.7), so it starts no run here (as 0.46.38 reads the schedule) — unless the water is on it.
					return self::idle_walk( $rule, $plan, (string) $start );
				}
				$first = '' !== $first ? $first : $from;
				// The doses from then on — and a real dose given no more than the gap before (in the water before, or
				// before the schedule came in force): the dose is real, it counts (never two days running).
				// Of those given before, only the last one (the run starts there: never a dose asked the day after it).
				$near  = Replay::add_days( $from, -max( 1, (int) $rule['gap'] ) );
				$since = static function ( array $days ) use ( $near, $from ) {
					$last = '';
					$out  = array();
					foreach ( $days as $day ) {
						if ( strcmp( (string) $day, $from ) >= 0 ) {
							$out[] = (string) $day;
						} elseif ( strcmp( (string) $day, $near ) >= 0 && strcmp( (string) $day, $last ) > 0 ) {
							$last = (string) $day;
						}
					}
					if ( '' !== $last ) {
						array_unshift( $out, $last );
					}
					return $out;
				};
				$counts        = $since( $doses );
				$next          = Replay::is_date( $join ) ? (string) $join : $first;
				$next          = Replay::is_date( $open ) && strcmp( $next, (string) $open ) < 0 ? (string) $open : $next; // Never before a To do could show it.
				$walk          = Courses::run( $rule, $plan, (string) $start, $counts, (string) $asof, $assume, $next, $finish, array_values( array_intersect( $arrive, $counts ) ) );
				$walk['fresh'] = $counts && strcmp( (string) $counts[0], $from ) < 0 ? (string) $counts[0] : $from; // Counted from then on.
				$walk['first'] = $first;
				return $walk;
			}
			if ( null !== $prev && ! empty( $prev['same'] ) && '' === $first && 'done' !== $old['state'] ) {
				// The same water under a changed schedule (a run's numbers too): the days before keep the rule they had —
				// the run goes on from where it stood (a broken run from its next dose), read with the new rule from there.
				$from_day = '';
				if ( 'broken' === $old['state'] ) {
					// Broken under the rule it had: it stays as it stood until a dose comes; that dose starts the run.
					foreach ( $doses as $day ) {
						if ( strcmp( (string) $day, (string) $old['next_due'] ) >= 0 && strcmp( (string) $day, (string) $asof ) <= 0 && ( '' === $from_day || strcmp( (string) $day, $from_day ) < 0 ) ) {
							$from_day = (string) $day;
						}
					}
					if ( '' === $from_day ) {
						$walk = Courses::run( $prev['rule'], $prev['plan'], (string) $prev['start'], $since_prev( $doses ), (string) $asof, $assume, (string) ( $prev['join'] ?? '' ), '', $since_prev( $arrive ) );
						// Numbered as that stint numbered it (its own run may have been numbered on from one before).
						return self::run_numbered( $walk, max( 0, (int) ( $prev['run'] ?? $old['run_no'] ) - (int) $old['run_no'] ) );
					}
				} else {
					foreach ( (array) $old['counted'] as $c ) {
						if ( (int) ( $c['run'] ?? 0 ) === (int) $old['run_no'] && 'logged' === (string) ( $c['how'] ?? '' ) && ( '' === $from_day || strcmp( (string) $c['date'], $from_day ) < 0 ) ) {
							$from_day = (string) $c['date'];
						}
					}
					// A dose of the run taken as given before it (the install day's assumption) stays as it was: the run
					// goes on from there, so a change never takes back a day already gone (ROUND-3 T2.2).
					foreach ( '' !== $from_day ? (array) $old['counted'] : array() as $c ) {
						if ( (int) ( $c['run'] ?? 0 ) === (int) $old['run_no'] && 'assumed' === (string) ( $c['how'] ?? '' ) && strcmp( (string) $c['date'], $from_day ) < 0 ) {
							$from_day = (string) $c['date'];
						}
					}
				}
				if ( Replay::is_date( $from_day ) ) {
					$keep_from = static function ( array $days ) use ( $from_day ) {
						return array_values( array_filter( $days, static function ( $day ) use ( $from_day ) {
							return strcmp( (string) $day, $from_day ) >= 0;
						} ) );
					};
					$walk          = Courses::run( $rule, $plan, (string) $start, $keep_from( $doses ), (string) $asof, $assume, $from_day, $finish, $keep_from( $arrive ) );
					$walk['fresh'] = $from_day;
					// Its runs are numbered on from those before (a broken run's next dose starts the next one).
					// (The stint before may itself have been numbered on from one before it: its own number counts.)
					return self::run_numbered( $walk, max( 0, (int) $old['run_no'] - ( 'broken' === $old['state'] ? 0 : 1 ) + max( 0, (int) ( $prev['run'] ?? $old['run_no'] ) - (int) $old['run_no'] ) ) );
				}
			}
			// The run goes on from the stint before: from the day that one began afresh, when it did.
			if ( null !== $prev && '' !== (string) ( $prev['fresh'] ?? '' ) ) {
				$doses  = $since_prev( $doses );
				$arrive = $since_prev( $arrive );
				$first  = '' !== $first ? $first : (string) ( $prev['join'] ?? '' );
				$walk   = Courses::run( $rule, $plan, (string) $start, $doses, (string) $asof, $assume, Replay::is_date( $join ) ? (string) $join : $first, $finish, $arrive );
				$walk['fresh'] = (string) $prev['fresh'];
				$walk['first'] = $first;
				return $walk;
			}
			if ( '' !== $first ) {
				$walk          = Courses::run( $rule, $plan, (string) $start, $doses, (string) $asof, $assume, Replay::is_date( $join ) ? (string) $join : $first, $finish, $arrive );
				$walk['first'] = $first;
				return $walk;
			}
		}
		return Courses::run( $rule, $plan, (string) $start, $doses, (string) $asof, $assume, $join, $finish, $arrive );
	}

	/**
	 * A walk numbered on from the runs before it (pure): its run number and
	 * its counted doses' run numbers moved up by $offset.
	 *
	 * @param array $walk   Courses::run().
	 * @param int   $offset Runs before it.
	 * @return array
	 */
	private static function run_numbered( array $walk, $offset ) {
		if ( (int) $offset > 0 ) {
			$walk['run_no'] = (int) $walk['run_no'] + (int) $offset;
			foreach ( (array) $walk['counted'] as $i => $c ) {
				$walk['counted'][ $i ]['run'] = (int) ( $c['run'] ?? 1 ) + (int) $offset;
			}
		}
		return $walk;
	}

	/**
	 * The doses of a medication that count for a group (pure): those of
	 * the water it stood in on each day, and which of them were the first
	 * of a water it came into (Courses::run(), $arrive).
	 *
	 * @param array[] $timeline  timeline().
	 * @param string  $med       Medication key.
	 * @param array   $med_doses medication => [ [ day, water, entered ], … ].
	 * @return array [ string[] doses, string[] arrive, array day => the day its first entry was made ('' = not known) ]
	 */
	private static function clock_doses( array $timeline, $med, array $med_doses ) {
		$doses   = array();
		$arrive  = array();
		$stint   = array();
		$entered = array();
		foreach ( $med_doses[ $med ] ?? array() as $dose ) {
			if ( ! in_array( $dose[1], self::waters_on( $timeline, $dose[0] ), true ) ) {
				continue;
			}
			$at                 = (string) ( $dose[2] ?? '' );
			$entered[ $dose[0] ] = isset( $entered[ $dose[0] ] ) && ( '' === $entered[ $dose[0] ] || ( '' !== $at && strcmp( $entered[ $dose[0] ], $at ) < 0 ) ) ? $entered[ $dose[0] ] : $at;
			$doses[] = $dose[0];
			// The first dose of the water it came into (on that day or after): the group now runs on that water's
			// days (Courses::run(), $arrive).
			$came = self::came_into( $timeline, $dose[1], $dose[0] );
			if ( ! isset( $stint[ $dose[1] . '|' . $came ] ) ) {
				$stint[ $dose[1] . '|' . $came ] = true;
				$arrive[]                         = $dose[0];
			}
		}
		return array( $doses, $arrive, $entered );
	}

	/**
	 * The day a schedule's quarantine ends, for done is done (pure): its
	 * bath / move step's day, else (a schedule with none, Trifecta) the
	 * last day any of its steps runs — the planned Clean Room day every
	 * screen shows (Line_Dates). 0 = none.
	 *
	 * @param array[] $steps Schedule.
	 * @return int
	 */
	private static function end_day( array $steps ) {
		$move = Line_Dates::move_day( $steps );
		return $move > 0 ? $move : Line_Dates::plan_end( $steps );
	}

	/**
	 * A run that asks nothing (pure): for a group judged for nothing more
	 * (done is done) on a medication it never ran — finished, no doses,
	 * no shift.
	 *
	 * @param array  $rule  Courses::rule().
	 * @param array  $plan  Courses::plan().
	 * @param string $start The group's day 1.
	 * @return array Courses::run()'s shape.
	 */
	private static function idle_walk( array $rule, array $plan, $start ) {
		$walk = Courses::run( $rule, $plan, (string) $start, array(), Replay::add_days( (string) $start, -1 ) );
		return array_merge(
			$walk,
			array(
				'idle'     => true,
				'state'    => 'done',
				'next_due' => '',
				'last_ok'  => '',
				'shift'    => 0,
				'extras'   => array(),
			)
		);
	}

	/**
	 * What a group's stints BEFORE the one it is in now say (pure). Each
	 * stint (a water, under the schedule it had then: stints()) is judged
	 * on that schedule, on the group's own day 1, for the days the group stood there — never on the schedule of
	 * the water it stands in now:
	 *
	 * - shifts: each stint's finish shift then ([ from, to, shift, water ]),
	 *   so its one-day steps stay what that water asked;
	 * - done: a run that read finished there stays finished (done is done);
	 * - kept: a run of a medication the stint it is in now has no run of,
	 *   from the last stint that had it — its red line stays until answered
	 *   (only for a dose due by the day it left: a dose after that was never
	 *   asked), and the shift it had then stays;
	 * - finished: the day it reached the bath and move day of that stint
	 *   with every run of it finished — judged for nothing more from then
	 *   (fin_day that day, fin_shift its shift, fin_walks its runs then);
	 * - now: the stint it is in now (water() walks it), prev: per
	 *   medication the last stint before it that had that run (stint_walk()).
	 *
	 * @param array  $clock     A clock (start, timeline).
	 * @param array  $waters    Every water.
	 * @param array  $med_doses medication => [ [ day, water ], … ].
	 * @param array  $option    normalize_option() (with the plan log).
	 * @param string $today     Site date.
	 * @return array
	 */
	private static function history( array $clock, array $waters, array $med_doses, array $option, $today ) {
		$out   = array(
			'shifts'    => array(),
			'done'      => array(),
			'kept'      => array(),
			'finished'  => '',
			'fin_shift' => 0,
			'fin_day'   => '',
			'fin_walks' => array(),
			'now'       => null,
			'prev'      => array(),
			'spent'     => array(), // The days it reached a stint's bath and move day, the day its schedule changed.
			'open'      => array(), // med => { walk, until }: an open red line of a run the stint it is in now has, done (spent).
		);
		$start = (string) $clock['start'];
		$today = (string) $today;
		if ( ! Replay::is_date( $start ) || strcmp( $start, $today ) > 0 ) {
			return $out;
		}
		$follow = ! empty( $option['finish_follows'] );
		$since  = (string) $option['since'];
		$line   = (array) $clock['timeline'];
		$stints = self::stints( $line, $waters, $option, $today );
		$prev   = static function ( array $c ) {
			return array(
				'rule'  => $c['rule'],
				'plan'  => $c['plan'],
				'start' => $c['start'],
				'until' => $c['until'],
				'fresh' => (string) ( $c['walk']['fresh'] ?? '' ),
				'join'  => (string) ( $c['walk']['join'] ?? '' ),
				'run'   => (int) ( $c['walk']['run_no'] ?? 1 ), // Its run number as that stint read it (numbered on from before).
			);
		};
		$cache = array();
		$doses = static function ( $med ) use ( &$cache, $line, $med_doses, $since, $start ) {
			if ( ! isset( $cache[ $med ] ) ) {
				list( $d, $a, $e ) = self::clock_doses( $line, (string) $med, $med_doses );
				$cache[ $med ]    = array( $d, $a, self::assume_line( $since, $start, $d, $e ), $e );
			}
			return $cache[ $med ];
		};
		$cur   = array(); // med => { rule, plan, water, until, walk (as of the day it left), start, from }
		$idle  = array(); // med => [ water, the day it left, the day it began (or the one before it began), rule, plan ]: the stint that asked nothing of it.
		// The stint right before this one, in this water, had the same run and asked nothing of it: { asof } (stint_walk()).
		$asked_nothing = static function ( $med, $w, $from, array $body ) use ( &$idle, $option ) {
			$was = $idle[ $med ] ?? null;
			$run = self::runs_of( $body, $option )[ $med ] ?? null;
			return null !== $was && null !== $run && (string) $was[0] === (string) $w && (string) $was[1] === (string) $from && $was[3] === $run['rule'] && $was[4] === $run['plan'] ? array( 'asof' => (string) $was[2] ) : array();
		};
		// A run's shift in a stint: its walk there — or, when that walk is not done but the run was done in a stint
		// before (done is done), as it was when it was done (water() reads it so too).
		$of    = static function ( $med, array $walk ) use ( &$out ) {
			return (int) ( isset( $out['done'][ $med ] ) ? $out['done'][ $med ]['shift'] : $walk['shift'] );
		};
		// A run kept from the last stint that had it (the stint it is in has none), read on a day: what that stint
		// asked by the day it left, with every dose of it the group got since, wherever it stood (real doses are the
		// record: a late dose given in other water closes it) — a dose it missed there is red as it would be there
		// (on its last day, then broken) until a dose of it comes; a dose due on or after the day it left was never
		// asked there. Its shift: as it stood when it left (doses of other water's own steps never move it) — or,
		// once a later dose finished it, its last needed dose's.
		$spent = array(); // med => true: done only because a schedule with a run of it came in on a day it reached its bath and move day.
		$keep  = static function ( $med, array $c, $asof ) use ( &$out, &$spent, &$keep, $doses ) {
			list( $d, $a, $as ) = $doses( $med );
			$days               = (int) $c['walk']['shift'];
			if ( 'done' === $c['walk']['state'] && ! isset( $out['done'][ $med ] ) ) {
				return array(
					'walk' => $c['walk'], // Done there: as it was there (its shift on that stint's plan).
					'days' => $days,
					'bump' => 0,
					'on'   => '',
				);
			}
			if ( isset( $out['done'][ $med ] ) ) {
				// Done in a stint before (done is done: the first time it read done, with the doses it counted then).
				$walk = $out['done'][ $med ];
				if ( isset( $spent[ $med ] ) ) {
					// Done only because its schedule came back on a day it reached its bath and move day: a dose missed in
					// the stint that ran it stays red until answered (its walk there); its shift stays the done one.
					$done = $out['done'][ $med ];
					unset( $out['done'][ $med ], $spent[ $med ] );
					$then = $keep( $med, $c, $asof )['walk'];
					$out['done'][ $med ] = $done;
					$spent[ $med ]       = true;
					$walk = in_array( $then['state'], array( 'last_day', 'broken' ), true ) ? $then : $walk;
				}
				return array(
					'walk' => $walk,
					'days' => (int) $out['done'][ $med ]['shift'],
					'bump' => 0,
					'on'   => '',
				);
			}
			$walk = self::stint_walk( $c['rule'], $c['plan'], $c['start'], $c['from'], $d, $a, (string) $asof, $as, $c['prev'], $c['join'], '', (string) ( $c['open'] ?? '' ) );
			if ( in_array( $walk['state'], array( 'last_day', 'broken' ), true ) && strcmp( (string) $walk['next_due'], (string) $c['until'] ) >= 0 ) {
				// Broken only after it left: as it stood after its last dose since, else as it stood when it left.
				$after = array_values( array_filter( $d, static function ( $day ) use ( $c, $asof ) {
					return strcmp( (string) $day, (string) $c['until'] ) >= 0 && strcmp( (string) $day, (string) $asof ) <= 0;
				} ) );
				$then  = $after ? self::stint_walk( $c['rule'], $c['plan'], $c['start'], $c['from'], $d, $a, max( $after ), $as, $c['prev'], $c['join'], '', (string) ( $c['open'] ?? '' ) ) : null;
				$walk  = null !== $then && ! in_array( $then['state'], array( 'last_day', 'broken' ), true ) ? $then : $c['walk'];
			}
			// Done since by a later dose: the finish follows its last needed dose — when that dose came before the
			// day the group finished without it (finished is finished: a dose on or after that day moves nothing).
			$bump = 'done' === $walk['state'] ? (int) $walk['shift'] : 0;
			$on   = 'done' === $walk['state'] && array() !== $walk['counted'] ? (string) end( $walk['counted'] )['date'] : '';
			return array(
				'walk' => $walk,
				'days' => $days,
				'bump' => $bump,
				'on'   => $on,
			);
		};
		// A run that began when the water came onto a schedule (its walk began afresh then) and had no dose logged while
		// the water was on it (none of the group's doses of it dated from that day to the day the water left that
		// schedule, a dose typed in later included) ended when the water left: from then on it moves no bath or move
		// day, as 0.46.38 reads the schedule; a dose after that never takes it up again. Its open red line stays until
		// answered ("log it now" logs a dose on its day: then it is a run with a dose, read as before).
		// The day it left counts too: that morning's To do was drawn on the schedule the day began with (a switch back
		// in the afternoon or evening), so a dose of it logged that day is this run's — unless the schedule the group
		// came onto that day asks a dose of that medication itself that day (then the dose is that schedule's).
		// Returns null for such a run with no dose, else the first day one of those doses was entered when that was
		// after the day the water left ('' = a run that did not begin so, a dose entered by the day it left, or on a day
		// not known): a dose of an ended run entered on or after the day the group reached its bath and move day
		// without that run moves nothing (finished is finished: kept_cut()).
		$ended = static function ( $med, array $c ) use ( $doses, $stints, $option, $start ) {
			$fresh = (string) ( $c['walk']['fresh'] ?? '' );
			if ( '' === $fresh ) {
				return '';
			}
			$until   = (string) $c['until'];
			$entered = (array) ( $doses( $med )[3] ?? array() );
			$first   = null;
			foreach ( $doses( $med )[0] as $day ) {
				$counts = strcmp( (string) $day, $fresh ) >= 0 && strcmp( (string) $day, $until ) < 0;
				if ( ! $counts && (string) $day === $until ) {
					$after = null;
					foreach ( $stints as $st ) {
						if ( (string) $st[0] === $until ) {
							$after = (array) $st[3];
							break;
						}
					}
					$counts = null === $after || ! self::asks_dose( $after, $option, (string) $med, $start, $until );
				}
				if ( $counts ) {
					$on    = (string) ( $entered[ $day ] ?? '' );
					$first = null === $first || '' === $on || ( '' !== $first && strcmp( $on, $first ) < 0 ) ? $on : $first;
				}
			}
			// A dose entered by the day the water left was there for the To do of the days after: a run with a dose.
			return null !== $first && strcmp( $first, $until ) <= 0 ? '' : $first;
		};
		foreach ( $stints as $st ) {
			list( $from, $left, $w, $body, $changed ) = $st;
			$now                            = '' === $left;
			if ( ( ! $now && strcmp( $left, $start ) <= 0 ) || empty( $body['quarantine'] ) ) {
				continue; // Left before its QT start, or no quarantine water.
			}
			foreach ( array() !== $out['spent'] ? self::runs_of( $body, $option ) : array() as $med => $run ) {
				// Its treatment was over when the schedule changed: the new one moves its bath and move day (as 0.46.38
				// reads it), never starts a run again (done is done).
				if ( ! isset( $out['done'][ $med ] ) ) {
					$out['done'][ $med ] = self::idle_walk( $run['rule'], $run['plan'], $start );
					$spent[ $med ]       = true;
				}
			}
			if ( $now ) {
				$out['now']  = $st; // The stint it is in now: water() walks it.
				$out['prev'] = array_map( static function ( array $c ) use ( $prev, $w, $from ) {
					// Right before it in the same water: a schedule change (a run's numbers too), not a move.
					return $prev( $c ) + array( 'same' => (string) $c['water'] === (string) $w && (string) $c['until'] === (string) $from );
				}, $cur );
				foreach ( $out['prev'] as $med => $c ) {
					$out['prev'][ $med ] += $asked_nothing( $med, $w, $from, $body );
				}
				break;
			}
			$rstart = $start;
			$begin  = self::latest( array( $from, $start ) );
			$seg    = self::runs_of( $body, $option );
			// A stint that ends with a schedule change: the change day is the new schedule's, so a dose given that day
			// is the new stint's, never this one's (read the same before and after it is logged).
			$upto = static function ( array $days ) use ( $changed, $left ) {
				return ! $changed ? $days : array_values( array_filter( $days, static function ( $day ) use ( $left ) {
					return strcmp( (string) $day, (string) $left ) < 0;
				} ) );
			};
			foreach ( $seg as $med => $run ) {
				if ( isset( $spent[ $med ] ) ) {
					// Done since its schedule came back on a day it reached its bath and move day: nothing of it is asked
					// here; the run it last stood in keeps its open red line (keep()).
					$seg[ $med ]['walk'] = $out['done'][ $med ];
					continue;
				}
				list( $d, $a, $as ) = $doses( $med );
				$d                  = $upto( $d );
				$a                  = $upto( $a );
				$pv                 = isset( $cur[ $med ] ) ? $prev( $cur[ $med ] ) + array( 'same' => (string) $cur[ $med ]['water'] === (string) $w && (string) $cur[ $med ]['until'] === (string) $from ) + $asked_nothing( $med, $w, $from, $body ) : null;
				$open               = self::open_day( $begin, $w, (string) ( $body['sig'] ?? '' ), (string) $med, $option, $start );
				$walk               = self::stint_walk( $run['rule'], $run['plan'], $rstart, $begin, $d, $a, $left, $as, $pv, '', '', $open );
				$join               = '';
				if ( array() === $walk['counted'] ) {
					// No dose of its own there: it joined that water's rhythm, as water() read it then.
					$first = (string) ( $walk['first'] ?? Replay::add_days( $rstart, (int) $run['plan']['days'][0] - 1 ) );
					$join  = self::rhythm_join( $run['rule'], $first, $begin, self::water_days( $med_doses, (string) $med, $w ), $rstart );
					if ( '' !== $join ) {
						$walk = self::stint_walk( $run['rule'], $run['plan'], $rstart, $begin, $d, $a, $left, $as, $pv, $join, '', $open );
					}
				}
				$seg[ $med ]['walk'] = $walk;
				if ( ! empty( $walk['idle'] ) ) {
					// It asked nothing there (stint_walk()): for the stints after, a stint with no run of it — and the
					// next one, when it has the same run, reads the run before as of the day this one began.
					$idle[ $med ] = array( (string) $w, (string) $left, (string) ( $pv['asof'] ?? $begin ), $run['rule'], $run['plan'] );
					continue;
				}
				unset( $idle[ $med ] );
				if ( 'done' === $walk['state'] && ! isset( $out['done'][ $med ] ) ) {
					$out['done'][ $med ] = $walk;
				}
				$cur[ $med ]         = array(
					'rule'  => $run['rule'],
					'plan'  => $run['plan'],
					'water' => $w,
					'until' => $left,
					'walk'  => $walk,
					'start' => $rstart,
					'from'  => $begin,
					'prev'  => $pv,
					'join'  => $join,
					'open'  => $open,
				);
			}
			// Its finish shift then: each run of it, and each run kept from a stint before (read on the day it left).
			$days  = 0;
			$bumps = array();
			foreach ( $cur as $med => $c ) {
				if ( isset( $seg[ $med ] ) ) {
					$days = max( $days, $of( $med, $seg[ $med ]['walk'] ) );
				}
			}
			$cut = self::kept_cut( $rstart, self::end_day( (array) $body['steps'] ), ( array_key_exists( 'follows', $body ) ? ! empty( $body['follows'] ) : $follow ) ? $days : 0 );
			foreach ( $cur as $med => $c ) {
				if ( isset( $seg[ $med ] ) ) {
					continue;
				}
				$k       = $keep( $med, $c, Replay::add_days( $left, -1 ) ); // As it stood on its last day there.
				$late    = $ended( $med, $c );
				if ( null === $late || ( '' !== $late && '' !== $cut && strcmp( $late, $cut ) >= 0 ) ) {
					$k['days'] = 0;
					$k['bump'] = 0;
				}
				$days    = max( $days, $k['days'] );
				$bumps[] = $k;
				if ( 'done' === $k['walk']['state'] && ! isset( $out['done'][ $med ] ) ) {
					// Done by its doses since, in a stint that has no run of it: done is done from here on too — a
					// rule switched on again, with other numbers or not, never reads it again (S6.2).
					$out['done'][ $med ] = $k['walk'];
				}
			}
			// The tick "the bath day follows the runs" as it was in that stint (a change of it is a change of schedule).
			$days = ( array_key_exists( 'follows', $body ) ? ! empty( $body['follows'] ) : $follow ) ? self::kept_bump( $days, $bumps, $rstart, self::end_day( (array) $body['steps'] ) ) : 0;
			$all  = true;
			foreach ( $seg as $med => $run ) {
				$all = $all && ( isset( $out['done'][ $med ] ) || 'done' === $run['walk']['state'] );
			}
			$move = self::end_day( (array) $body['steps'] );
			$fin  = $move > 0 && $all ? Replay::add_days( $rstart, $move - 1 + $days ) : '';
			$out['shifts'][] = array( $from, $left, $days, $w );
			$at_fin          = '' !== $fin && in_array( $fin, $out['spent'], true ); // A day it reached one already.
			if ( $changed && '' !== $fin && $fin === $left ) {
				$out['spent'][] = $left; // Its treatment was over (D6): see above.
			}
			if ( '' !== $fin && ( $changed ? strcmp( $fin, $left ) < 0 : strcmp( $fin, $left ) <= 0 ) ) {
				// It reached that stint's bath and move day with every run of it finished (that day came while it stood
				// there, also when it moved on that day): finished is finished, on that day. A day whose schedule changed
				// is the schedule it ended on (D6): the one before finishes nobody on it. A bath and move day before the
				// stint began is the day it began — unless the group reached a bath and move day on that very day
				// already (a stint before, the day its schedule changed): then that day, as 0.46.38 reads it.
				$out['finished']  = $at_fin ? $fin : self::latest( array( $fin, $from ) );
				$out['fin_shift'] = $days;
				$out['fin_day']   = $out['finished']; // Never a day before it came into that water (water() shows the same).
				foreach ( $cur as $med => $c ) {
					list( $d, $a, $as ) = $doses( $med );
					$then               = self::stint_walk( $c['rule'], $c['plan'], $c['start'], $c['from'], $d, $a, $out['finished'], $as, $c['prev'], $c['join'], '', (string) ( $c['open'] ?? '' ) );
					$out['fin_walks'][ $med ] = $out['done'][ $med ] ?? ( 'done' === $then['state'] ? $then : $c['walk'] );
				}
				break;
			}
		}
		// The runs the stint it is in now has none of (any, once it finished): kept from the last stint that had them.
		$here = null !== $out['now'] ? self::runs_of( $out['now'][3], $option ) : array();
		foreach ( $cur as $med => $c ) {
			if ( isset( $here[ $med ] ) && '' === $out['finished'] ) {
				if ( isset( $spent[ $med ] ) ) {
					// The schedule it stands in now has this run, done (above): a dose the run it last stood in missed
					// stays red until answered (ROUND-6E R11) — its line only; its shift stays the done one (water()).
					$walk = $keep( $med, $c, $today )['walk'];
					if ( in_array( $walk['state'], array( 'last_day', 'broken' ), true ) ) {
						$out['open'][ $med ] = array(
							'walk'  => $walk,
							'until' => $c['until'],
						);
					}
				}
				continue;
			}
			$k    = $keep( $med, $c, $today );
			$late = $ended( $med, $c );
			if ( null === $late ) {
				$k['days'] = 0;
				$k['bump'] = 0;
			}
			$walk = $k['walk'];
			$days = $k['days'];
			$bump = $k['bump'];
			$on   = $k['on'];
			$out['kept'][ $med ] = array(
				'rule'  => $c['rule'],
				'plan'  => $c['plan'],
				'water' => $c['water'],
				'until' => $c['until'],
				'walk'  => $walk,
				'shift' => $follow ? $days : 0,
				'bump'  => $follow ? $bump : 0,
				'on'    => $on,
				'late'  => (string) $late, // The day its first dose was entered, for a run that ended with none (water()).
			);
		}
		return $out;
	}

	/**
	 * Finished is finished for a dose typed in later (pure): the groups of
	 * a water that had reached their bath and move day, read with the doses
	 * in the log before a day, and that a dose of this water entered on
	 * that day or later (a "log it now", a dose typed in late, dated back)
	 * would put later or take off it — the To do of the days between was
	 * read without that dose (ROUND-6E R8; an ended run's dose the same:
	 * kept_cut()). Such a group keeps that day: it reads as finished then
	 * — its finish, its shift, the stints' shifts and its runs as they were
	 * read then, as for a group that finished in a stint before (water());
	 * every dose stays in the log and closes what it answers. A dose that
	 * brings the day earlier is read as before.
	 *
	 * @param array  $water          The water (key, steps, groups).
	 * @param array  $waters         Every water.
	 * @param array  $pools          Every water's rows by day.
	 * @param array  $med_doses      medication => [ [ day, water, entered ], … ].
	 * @param array  $events_by_stay Stay id => events.
	 * @param array  $by_id          Tanks by id.
	 * @param array  $answers        answers().
	 * @param array  $option         normalize_option().
	 * @param string $today          Site date.
	 * @param string $look_back      As water().
	 * @param float  $floor          As water().
	 * @param mixed  $tz             Zone.
	 * @param int    $qt_fence       As water().
	 * @return array stay id => { day: the day it reached, clock: that read's clock, walks: its runs of this water then }.
	 */
	private static function late_finish( array $water, array $waters, array $pools, array $med_doses, array $events_by_stay, array $by_id, array $answers, array $option, $today, $look_back, $floor, $tz, $qt_fence ) {
		$key   = (string) $water['key'];
		$first = '';
		foreach ( $water['groups'] as $stay ) {
			$start = self::start_of( $stay );
			$first = Replay::is_date( $start ) && ( '' === $first || strcmp( $start, $first ) < 0 ) ? $start : $first;
		}
		// The days a dose of this water was entered after its own day (after the first group's QT start).
		$late = array();
		foreach ( '' !== $first ? $med_doses : array() as $list ) {
			foreach ( $list as $dose ) {
				$on = (string) ( $dose[2] ?? '' );
				if ( (string) $dose[1] === $key && '' !== $on && strcmp( $on, (string) $dose[0] ) > 0 && strcmp( $on, $first ) > 0 && strcmp( $on, (string) $today ) <= 0 ) {
					$late[ $on ] = true;
				}
			}
		}
		if ( ! $late ) {
			return array();
		}
		ksort( $late );
		$now  = self::water( $water, $waters, $pools, $med_doses, $events_by_stay, $by_id, $answers, $option, $today, $look_back, $floor, $tz, $qt_fence, true );
		$out  = array();
		$done = array();
		foreach ( array_keys( $late ) as $on ) {
			$before = array();
			foreach ( $med_doses as $med => $list ) {
				$before[ $med ] = array_values( array_filter( $list, static function ( $dose ) use ( $on, $key ) {
					$at = (string) ( $dose[2] ?? '' );
					return (string) $dose[1] !== $key || '' === $at || strcmp( $at, $on ) < 0 || strcmp( $at, (string) $dose[0] ) <= 0;
				} ) );
			}
			$then = self::water( $water, $waters, $pools, $before, $events_by_stay, $by_id, $answers, $option, $today, $look_back, $floor, $tz, $qt_fence, true );
			foreach ( $then['clocks'] as $clock ) {
				$id  = (int) $clock['id'];
				$fin = (string) ( $then['finished'][ $id ] ?? '' );
				if ( isset( $done[ $id ] ) || '' === $fin || strcmp( $fin, (string) $on ) > 0 ) {
					continue; // Not at its bath and move day yet by then: that dose is read as before.
				}
				$done[ $id ] = true;
				$was         = (string) ( $now['finished'][ $id ] ?? '' );
				if ( '' === $was || strcmp( $was, $fin ) > 0 ) {
					$walks = array();
					foreach ( (array) $then['courses'] as $med => $course ) {
						if ( isset( $course['per_group'][ $id ] ) && empty( $course['kept'] ) && empty( $course['kept_of'][ $id ] ) ) {
							$walks[ $med ] = $course['per_group'][ $id ];
						}
					}
					$out[ $id ] = array(
						'day'   => $fin,
						'clock' => $clock,
						'walks' => $walks,
					);
				}
			}
		}
		return $out;
	}

	/**
	 * The day a group reaches its bath and move day without the runs kept
	 * from a stint before (pure): a dose of a run that ended with none
	 * (history()) entered on or after that day moves nothing — the To do
	 * of that day and after was read without it (finished is finished).
	 * '' = none (a plan with no end).
	 *
	 * @param string $rstart The plan's day 1.
	 * @param int    $end    end_day() of the plan (0 = none).
	 * @param int    $days   The finish shift without the kept runs.
	 * @return string
	 */
	private static function kept_cut( $rstart, $end, $days ) {
		return (int) $end > 0 && Replay::is_date( $rstart ) ? Replay::add_days( (string) $rstart, (int) $end - 1 + (int) $days ) : '';
	}

	/**
	 * One quarantine water's part of room() (pure): the groups that stand
	 * in it now — their copper start, their runs (walked on the plan of
	 * this water as it is now, for the stint they are in: since they came,
	 * or since its schedule last changed), the finish shift, the steps they
	 * run today, and the red lines of their runs and of their copper
	 * start. The one-day steps are worked out for the whole room afterwards
	 * (step_lines()): they are facts about a water and a day, wherever the
	 * groups are now.
	 *
	 * Every group is a clock of its own, on its own QT start. Only judged
	 * groups come here (judged()): a Spa building's water.
	 *
	 * Two lines per group. The ALERT line (the install day, "Count missed
	 * steps from today", the day the group was first entered, the day its
	 * day 1 last changed — day_one_changed(); never a later bag or a day
	 * retyped to the same day; the day an answer ended its hold) only
	 * decides which one-day steps are LISTED (a run's red line: only the
	 * button). The ASSUMPTION line is the install day and nothing else
	 * (assume_line()), the only one a run's walk sees (Courses::run()). A
	 * schedule change is neither: the days before it keep the schedule they
	 * had (the plan log). So nothing pressed ever changes a walk, a shift
	 * or a finish day.
	 *
	 * An alert is a fact about a group, never keyed by the water it stands
	 * in now: a run's red line is (group, medication, kind, the due day
	 * missed) and the copper start (group, QT start); an answer is stored
	 * for each group of the line it answered (answers()['facts']). Lines
	 * are for reading: the run facts of one medication and kind of the
	 * groups in this water share one line (its day the earliest, each
	 * group's dose named when they differ); groups held from one day,
	 * judged in one water, that moved together share one line.
	 *
	 * @param array  $water          The water (key, type, label, area, steps, template, runs_default, start, setup, groups, sig).
	 * @param array  $waters         Every water of the room (key => the same shape).
	 * @param array  $pools          Every water's rows by day (water => day => rows).
	 * @param array  $med_doses      medication => [ [ day, water ], … ] (every water).
	 * @param array  $events_by_stay Stay id => events.
	 * @param array  $by_id          Tanks by id.
	 * @param array  $answers        answers() (live, facts).
	 * @param array  $option         normalize_option() (with the plan log).
	 * @param string $today          Site date.
	 * @param string $look_back      today − LOOK_BACK (one-day steps only).
	 * @param float  $floor          Copper floor.
	 * @param mixed  $tz             Zone.
	 * @param int    $qt_fence       Replay::state()'s qt_start_fence (day_one_changed()).
	 * @param bool   $pre            A read for late_finish() only (no read of its own inside).
	 * @return array
	 */
	private static function water( array $water, array $waters, array $pools, array $med_doses, array $events_by_stay, array $by_id, array $answers, array $option, $today, $look_back, $floor, $tz, $qt_fence = 0, $pre = false ) {
		$key      = (string) $water['key'];
		$live     = (array) $answers['live'];
		$facts    = (array) $answers['facts'];
		// The schedule as each group reads it (0.46.41): a step whose day is a rule falls on another day for another QT
		// start. One read per weekday a QT started on; without such a step they are all the same one.
		$reads    = array();
		$read_for = static function ( $start ) use ( &$reads, $water, $waters, $option ) {
			$k = Replay::is_date( $start ) ? Protocol::weekday_of( $start ) : 0;
			if ( ! isset( $reads[ $k ] ) ) {
				$reads[ $k ] = self::read_for( $water, $waters, $option, (string) $start );
			}
			return $reads[ $k ];
		};
		$runs     = $water['groups'] ? $read_for( self::start_of( reset( $water['groups'] ) ) )['runs'] : self::runs_of( $water, $option ); // (And what the other groups' own days make, below.)
		$seen     = $pre ? array() : self::late_finish( $water, $waters, $pools, $med_doses, $events_by_stay, $by_id, $answers, $option, $today, $look_back, $floor, $tz, $qt_fence );
		unset( $look_back, $floor );

		// The clocks: each group on its own QT start.
		$reach = array();
		$own   = array();
		foreach ( $water['groups'] as $stay ) {
			if ( ! empty( $stay['qt_waiting'] ) ) {
				continue; // Its QT start is still to come: nothing of it is judged.
			}
			$events = array();
			foreach ( $events_by_stay[ (int) $stay['id'] ] ?? array() as $event ) {
				if ( strcmp( Replay::event_day( $event, $tz ), $today ) <= 0 ) {
					$events[] = $event;
				}
			}
			$start   = Replay::is_date( $stay['qt_start_date'] ?? null ) ? (string) $stay['qt_start_date'] : (string) ( $stay['checkin_date'] ?? '' );
			$clock   = array(
				'id'       => (int) $stay['id'],
				'member'   => (string) ( $stay['member'] ?? (int) $stay['id'] ),
				'aliases'  => (array) ( $stay['aliases'] ?? array() ),
				'stays'    => array( (int) $stay['id'] ),
				'groups'   => array( $stay ),
				'start'    => $start,
				'rstart'   => $start,
				'personal' => self::latest( array( ! empty( $stay['early'] ) ? '' : self::first_known( $events, $tz, $events_by_stay ), ! empty( $stay['early'] ) ? '' : self::day_one_changed( $stay, $events, $today, $tz, $qt_fence ), (string) ( $stay['known_on'] ?? '' ) ) ),
				'timeline' => self::stay_line( $stay, $key, $events_by_stay, $by_id, $today, $tz ),
				'water'    => $key,
			);
			$clock  += array( 'on' => $read_for( $start ) );
			$clock  += array( 'hist' => self::history( $clock, $clock['on']['waters'], $med_doses, $clock['on']['option'], $today ) );
			if ( isset( $seen[ (int) $stay['id'] ] ) ) {
				// Finished is finished for a dose typed in later (late_finish()): its finish as it was read then.
				$then = (array) $seen[ (int) $stay['id'] ]['clock']['hist'];
				foreach ( array( 'finished', 'fin_shift', 'fin_day', 'fin_walks', 'shifts' ) as $field ) {
					$clock['hist'][ $field ] = $then[ $field ];
				}
				foreach ( $clock['hist']['kept'] as $med => $k ) {
					$clock['hist']['kept'][ $med ]['shift'] = (int) ( $then['kept'][ $med ]['shift'] ?? 0 );
					$clock['hist']['kept'][ $med ]['bump']  = (int) ( $then['kept'][ $med ]['bump'] ?? 0 );
				}
				if ( '' === (string) $clock['hist']['finished'] ) {
					// Reached in the stint it is in now, in that read: finished on that day, its runs as they were then.
					$clock['hist']['finished']  = (string) $seen[ (int) $stay['id'] ]['day'];
					$clock['hist']['fin_day']   = (string) $seen[ (int) $stay['id'] ]['day'];
					$clock['hist']['fin_shift'] = (int) $seen[ (int) $stay['id'] ]['clock']['shift'];
					$clock['hist']['fin_walks'] = $seen[ (int) $stay['id'] ]['walks'] + (array) $clock['hist']['fin_walks'];
				}
			}
			$own[]   = $clock;
			$reach[] = array( $clock['start'], array_values( array_unique( array_column( $clock['timeline'], 1 ) ) ) );
		}

		$held   = array();
		$judged = array();
		foreach ( $own as $clock ) {
			if ( ! Replay::is_date( $clock['start'] ) || strcmp( $clock['start'], $today ) > 0 ) {
				continue;
			}
			$cs = self::start_check( $clock, $clock['on']['waters'], $pools, $facts, $clock['on']['option'], $today );
			if ( is_array( $cs ) && 'held' === $cs['state'] ) {
				$clock['copper'] = $cs;
				$held[]          = $clock;
				continue;
			}
			if ( is_array( $cs ) && 'old' === $cs['state'] ) {
				continue; // Started longer ago than the log is read: judged for nothing.
			}
			$clock['answered_on'] = is_array( $cs ) && 'answered' === $cs['state'] ? (string) $cs['on'] : '';
			// "QT starts today" answered with no copper: the day-1 copper step is due that day like any step.
			$clock['cu_judged'] = is_array( $cs ) && 'answered' === $cs['state'] && 'started' === $cs['verb'] && (string) $cs['on'] === (string) $clock['start'];
			$judged[]           = $clock;
		}

		// The runs: each clock's own walk on the plan of this water, for the stint it is in (since it came, or since the
		// schedule last changed: stint_walk()); one that has no dose yet joins the water's rhythm. A group that
		// finished in a stint before this one is judged for nothing more (done is done): its runs stay as they were.
		$walks = array();
		$kept  = array(); // med => at => the day it left the stint whose run it was (its red line: a dose due by then).
		$rules = array();
		foreach ( $judged as $at => $clock ) {
			$now                         = $clock['hist']['now'];
			$judged[ $at ]['begin']      = null !== $now ? self::latest( array( (string) $now[0], $clock['start'] ) ) : $clock['start'];
			$runs                       += $clock['on']['runs'];
		}
		foreach ( $runs as $med => $run ) {
			$rules[ $med ] = $run['rule'];
			foreach ( $judged as $at => $clock ) {
				$run = $clock['on']['runs'][ $med ] ?? null;
				if ( null === $run ) {
					continue; // No run of it on this group's days.
				}
				list( $doses, $arrive, $entered ) = self::clock_doses( $clock['timeline'], (string) $med, $med_doses );
				$judged[ $at ]['doses'][ $med ]   = $doses;
				$judged[ $at ]['arrive'][ $med ]  = $arrive;
				$judged[ $at ]['assume'][ $med ]  = self::assume_line( (string) $option['since'], $clock['start'], $doses, $entered );
				$judged[ $at ]['open'][ $med ]    = self::open_day( $judged[ $at ]['begin'], $key, null !== $clock['hist']['now'] ? (string) ( $clock['hist']['now'][3]['sig'] ?? '' ) : $clock['on']['sig'], (string) $med, $clock['on']['option'], $clock['start'] );
				$hist                            = $clock['hist'];
				if ( '' !== $hist['finished'] ) {
					// Finished: what it missed before stays red; else done as it was, or nothing at all.
					$then = $hist['kept'][ $med ]['walk'] ?? null;
					if ( null === $then || ! in_array( $then['state'], array( 'last_day', 'broken' ), true ) ) {
						$then = $hist['fin_walks'][ $med ] ?? null;
						$then = null !== $then && 'done' === $then['state'] ? $then : self::idle_walk( $run['rule'], $run['plan'], $clock['rstart'] );
					} else {
						$kept[ $med ][ $at ] = (string) $hist['kept'][ $med ]['until'];
					}
					$walks[ $med ][ $at ] = $then;
					continue;
				}
				$walks[ $med ][ $at ] = self::stint_walk( $run['rule'], $run['plan'], $clock['rstart'], $judged[ $at ]['begin'], $doses, $arrive, $today, $judged[ $at ]['assume'][ $med ], $hist['prev'][ $med ] ?? null, '', '', $judged[ $at ]['open'][ $med ] );
			}
		}
		// Done is done: a run that read finished in a stint before this one stays finished here, as it was then — a
		// later dose in this water, a changed rule or another plan never reads it again, not even as done another way.
		$done = array();
		foreach ( $runs as $med => $run ) {
			foreach ( $judged as $at => $clock ) {
				if ( isset( $clock['on']['runs'][ $med ], $clock['hist']['done'][ $med ] ) && '' === $clock['hist']['finished'] ) {
					$done[ $med ][ $at ]  = $clock['hist']['done'][ $med ];
					$walks[ $med ][ $at ] = $clock['hist']['done'][ $med ];
				}
			}
		}
		// The runs of a medication this stint has none of, kept from the stint the group last stood in that had it.
		$extra_runs = array();
		foreach ( $judged as $at => $clock ) {
			foreach ( (array) $clock['hist']['kept'] as $med => $k ) {
				if ( isset( $clock['on']['runs'][ $med ] ) ) {
					continue; // This water's own run (a group that finished: above).
				}
				$walks[ $med ][ $at ]       = $k['walk'];
				$kept[ $med ][ $at ]        = (string) $k['until'];
				$rules[ $med ]              = $k['rule'];
				$extra_runs[ $med ]['plan'] = $extra_runs[ $med ]['plan'] ?? $k['plan'];
			}
		}
		$shift = array();
		$why   = array();
		foreach ( $runs as $med => $run ) {
			foreach ( $judged as $at => $clock ) {
				$run = $clock['on']['runs'][ $med ] ?? null;
				if ( null === $run ) {
					continue;
				}
				$finished = '' !== $clock['hist']['finished'];
				$walk     = $walks[ $med ][ $at ];
				if ( array() === $walk['counted'] && ! $finished ) {
					// No dose of its own yet: it joins the rhythm of this water's run (rhythm_join()).
					$first = (string) ( $walk['first'] ?? Replay::add_days( $clock['rstart'], (int) $run['plan']['days'][0] - 1 ) );
					$join  = self::rhythm_join( $run['rule'], $first, $clock['begin'], self::water_days( $med_doses, (string) $med, $key ), $clock['rstart'] );
					if ( '' !== $join ) {
						$walks[ $med ][ $at ] = self::stint_walk( $run['rule'], $run['plan'], $clock['rstart'], $clock['begin'], $clock['doses'][ $med ], $clock['arrive'][ $med ], $today, $clock['assume'][ $med ], $clock['hist']['prev'][ $med ] ?? null, $join, '', $clock['open'][ $med ] );
					}
				}
				if ( ! empty( $option['finish_follows'] ) && ! $finished && ! isset( $kept[ $med ][ $at ] ) ) {
					if ( (int) $walks[ $med ][ $at ]['shift'] > (int) ( $shift[ $at ] ?? 0 ) ) {
						$why[ $at ] = self::moved_why( $med, $walks[ $med ][ $at ] ); // Why the finish moved (Past_Due's finish_after_ready).
					}
					$shift[ $at ] = max( $shift[ $at ] ?? 0, (int) $walks[ $med ][ $at ]['shift'] );
				}
			}
		}
		foreach ( $judged as $at => $clock ) {
			$hist    = $clock['hist'];
			$end_day = $clock['on']['end'];
			if ( '' !== $hist['finished'] ) {
				// Finished is finished: its Clean Room day stays the day it finished (this water's own end may be another
				// day, before or after it — the shift says the difference, below 0 too).
				$shift[ $at ] = $end_day > 0 ? Courses::apart( Replay::add_days( $clock['rstart'], $end_day - 1 ), (string) $hist['fin_day'] ) : (int) $hist['fin_shift'];
				continue;
			}
			// A run that ended with no dose, whose first dose was entered on or after the day the group reached its bath and
			// move day without it, moves nothing (history(), kept_cut()).
			$cut = self::kept_cut( $clock['rstart'], $end_day, (int) ( $shift[ $at ] ?? 0 ) );
			foreach ( $hist['kept'] as $med => $k ) {
				if ( '' !== (string) ( $k['late'] ?? '' ) && '' !== $cut && strcmp( (string) $k['late'], $cut ) >= 0 ) {
					$hist['kept'][ $med ]['shift'] = 0;
					$hist['kept'][ $med ]['bump']  = 0;
				}
			}
			foreach ( $hist['kept'] as $med => $k ) {
				if ( (int) $k['shift'] > (int) ( $shift[ $at ] ?? 0 ) ) {
					$why[ $at ]   = self::moved_why( $med, $k['walk'] );
					$shift[ $at ] = (int) $k['shift'];
				}
			}
			$was = (int) ( $shift[ $at ] ?? 0 );
			$now = self::kept_bump( $was, array_values( $hist['kept'] ), $clock['rstart'], $end_day );
			if ( $now > $was ) {
				foreach ( $hist['kept'] as $med => $k ) {
					if ( (int) ( $k['bump'] ?? 0 ) === $now ) {
						$why[ $at ] = self::moved_why( $med, $k['walk'] );
					}
				}
				$shift[ $at ] = $now;
			}
		}
		// Extras are listed before the (moved) finish only.
		$out_runs = array();
		foreach ( $runs as $med => $run ) {
			$out_runs[ $med ]['per_group'] = array();
			foreach ( $judged as $at => $clock ) {
				$run      = $clock['on']['runs'][ $med ] ?? null;
				$move_day = $clock['on']['move'];
				if ( null === $run ) {
					continue;
				}
				if ( $move_day > 0 && ! isset( $done[ $med ][ $at ] ) && '' === $clock['hist']['finished'] ) {
					$finish               = Replay::add_days( $clock['rstart'], $move_day - 1 + ( $shift[ $at ] ?? 0 ) );
					$walks[ $med ][ $at ] = self::stint_walk( $run['rule'], $run['plan'], $clock['rstart'], $clock['begin'], $judged[ $at ]['doses'][ $med ], $judged[ $at ]['arrive'][ $med ], $today, $judged[ $at ]['assume'][ $med ], $clock['hist']['prev'][ $med ] ?? null, self::join_of( $walks[ $med ][ $at ] ), $finish, $judged[ $at ]['open'][ $med ] );
				}
				foreach ( $clock['stays'] as $stay_id ) {
					if ( empty( $walks[ $med ][ $at ]['idle'] ) ) {
						$out_runs[ $med ]['per_group'][ $stay_id ] = $walks[ $med ][ $at ]; // Not a run it never ran.
					}
				}
				$out_runs[ $med ]['rule'] = $run['rule'];
				$out_runs[ $med ]['plan'] = $run['plan'];
			}
		}
		foreach ( $extra_runs as $med => $info ) {
			$others = isset( $out_runs[ $med ]['rule'] ); // Another group here runs it, on its own days (0.46.41).
			foreach ( $kept[ $med ] as $at => $until ) {
				foreach ( $judged[ $at ]['stays'] as $stay_id ) {
					$out_runs[ $med ]['per_group'][ $stay_id ] = $walks[ $med ][ $at ];
					if ( $others && ! isset( $judged[ $at ]['on']['runs'][ $med ] ) ) {
						$out_runs[ $med ]['kept_of'][ $stay_id ] = true;
					}
				}
			}
			if ( $others ) {
				continue;
			}
			$out_runs[ $med ]['rule'] = $rules[ $med ];
			$out_runs[ $med ]['plan'] = $info['plan'];
			$out_runs[ $med ]['kept'] = true; // Not this water's run: a stint the group stood in before.
		}

		// The bath and the move day a shift puts in force, said as soon as it moves (planned → now).
		$bath = array();
		foreach ( $judged as $at => $clock ) {
			$move_day = $clock['on']['move'];
			if ( $move_day > 0 && (int) ( $shift[ $at ] ?? 0 ) > 0 ) {
				$planned     = Replay::add_days( $clock['rstart'], $move_day - 1 );
				$bath[ $at ] = array(
					'planned' => $planned,
					'now'     => Replay::add_days( $planned, (int) $shift[ $at ] ),
				);
			}
		}
		$moves_out  = array();
		$steps_out  = array();
		$shift_out  = array();
		$why_out    = array();
		$todo_out   = array();
		$extras_out   = array();
		$finished_out = array();
		foreach ( $held as $clock ) {
			// A held group is fed; nothing else is due for it until its QT starts.
			$fed = self::feed_only( $clock['on']['steps'] );
			foreach ( $clock['stays'] as $stay_id ) {
				$todo_out[ $stay_id ] = $fed;
			}
		}
		$step_clocks = array();
		foreach ( $judged as $at => $clock ) {
			// A group that reached its bath and move day with every run finished is judged for nothing more.
			$all      = true;
			$steps    = $clock['on']['steps'];
			$mine     = $clock['on']['runs'];
			$move_day = $clock['on']['move'];
			$end_day  = $clock['on']['end'];
			foreach ( $mine as $med => $run ) {
				$all = $all && 'done' === $walks[ $med ][ $at ]['state'];
			}
			$finish   = $end_day > 0 ? Replay::add_days( $clock['rstart'], $end_day - 1 + (int) ( $shift[ $at ] ?? 0 ) ) : '';
			$finished = $all && '' !== $finish && strcmp( $today, $finish ) >= 0 ? $finish : '';
			$shown    = $finished;
			if ( '' !== $finished ) {
				// Judged for nothing more from the day it reached that day standing here (one that came in after this
				// water's plan had ended, or whose schedule or finish tick changed after it, finished the day this stint
				// began: that is its day, and every screen shows it — never a day the stint before did not end it on;
				// what was due before that day stays).
				// (Not when it reached a bath and move day on that very day already, in a stint before, the day its
				// schedule changed: that day stands, as 0.46.38 reads it — history() the same.)
				$finished = in_array( $finished, (array) ( $clock['hist']['spent'] ?? array() ), true ) ? $finished : self::latest( array( $finished, (string) $clock['begin'] ) );
				if ( '' === $clock['hist']['finished'] && strcmp( $finished, $finish ) > 0 ) {
					$shift[ $at ] = Courses::apart( Replay::add_days( $clock['rstart'], $end_day - 1 ), $finished );
					$shown        = $finished;
				}
			}
			if ( '' !== $clock['hist']['finished'] ) {
				$finished = (string) $clock['hist']['finished']; // Finished in a stint before this one.
			}
			$eff       = self::effective_steps( $steps, array_keys( $mine ), max( 0, (int) ( $shift[ $at ] ?? 0 ) ), $move_day );
			$day_walks = array();
			foreach ( $mine as $med => $run ) {
				// A group that finished in a stint before this one is asked for no dose of a run here.
				$day_walks[ $med ] = '' !== $clock['hist']['finished'] ? self::idle_walk( $run['rule'], $run['plan'], $clock['rstart'] ) : $walks[ $med ][ $at ];
			}
			$now = self::today_steps( $steps, $mine, $day_walks, $clock['rstart'], $today, max( 0, (int) ( $shift[ $at ] ?? 0 ) ), $move_day, $key, $live );
			foreach ( $mine as $med => $run ) {
				foreach ( self::run_lines_today( (string) $med, $run['rule'], $run['plan'], $day_walks[ $med ], $clock['rstart'], $today, $key, $live ) as $line ) {
					if ( 'extra' === $line['kind'] ) {
						$extras_out[ $key . '|course:' . $med . '|' . $today ] = array(
							'id'    => $key . '|course:' . $med . '|' . $today,
							'water' => $key,
							'med'   => (string) $med,
							'date'  => (string) $today,
						);
					}
				}
			}
			foreach ( $clock['stays'] as $stay_id ) {
				$steps_out[ $stay_id ] = $eff;
				$shift_out[ $stay_id ] = (int) ( $shift[ $at ] ?? 0 );
				if ( isset( $why[ $at ] ) && (int) ( $shift[ $at ] ?? 0 ) > 0 ) {
					$why_out[ $stay_id ] = $why[ $at ];
				}
				if ( isset( $bath[ $at ] ) ) {
					$moves_out[ $stay_id ] = $bath[ $at ];
				}
				$todo_out[ $stay_id ] = $now;
			}
			$step_clocks[] = $clock + array(
				'shift'    => (int) ( $shift[ $at ] ?? 0 ),
				'shifts'   => (array) $clock['hist']['shifts'],
				'finished' => $finished,
				'fin_day'  => (string) $clock['hist']['fin_day'],
			);
			if ( '' !== $finished ) {
				foreach ( $clock['stays'] as $stay_id ) {
					// Its Clean Room day (the day it finished, in the stint it did): the screens show it.
					$finished_out[ $stay_id ] = '' !== (string) $clock['hist']['fin_day'] ? (string) $clock['hist']['fin_day'] : $shown;
				}
			}
		}

		// The runs' red lines: a fact per group (medication, kind, the due day missed); the unanswered facts of the
		// groups in this water share ONE line per medication and kind — a dose on its last day, a broken run —, its
		// day the earliest of them.
		$items_run = array();
		$reset     = (string) $option['reset'];
		foreach ( $out_runs as $med => $info ) {
			$cands = array(
				'broken'   => array(),
				'last_day' => array(),
			);
			foreach ( $judged as $at => $clock ) {
				if ( ! isset( $walks[ $med ][ $at ] ) ) {
					continue;
				}
				$walk  = $walks[ $med ][ $at ];
				$until = $kept[ $med ][ $at ] ?? null;
				$over  = isset( $done[ $med ][ $at ], $clock['hist']['open'][ $med ] );
				if ( $over ) {
					// This water's run is done for it (its schedule came back on a day it reached its bath and move day):
					// the open line of the run it last stood in stays until answered (history()).
					$walk  = $clock['hist']['open'][ $med ]['walk'];
					$until = (string) $clock['hist']['open'][ $med ]['until'];
				}
				// A late dose is red where the rule says so; a missed FIRST dose always is (the second dose's
				// grace, such as the fluke treatment's day 7, is about the gap after a dose, not the first).
				$late = 'last_day' === $walk['state'] && ( ! empty( $info['rule']['late_red'] ) || '' === (string) $walk['last'] );
				if ( ! $late && 'broken' !== $walk['state'] ) {
					continue;
				}
				if ( null !== $until && strcmp( (string) $walk['next_due'], $until ) >= 0 ) {
					continue; // Due on or after the day it left the stint that runs it: never asked there.
				}
				if ( ! self::run_shown( $clock['on']['option'], $key, (string) $med, (string) $walk['next_due'], 'broken' === $walk['state'] ? (string) $walk['last_ok'] : Replay::add_days( $today, -1 ), (string) $clock['rstart'] ) ) {
					continue; // No To do of those days could show the dose (ROUND-5 S6.5): the walk itself is untouched.
				}
				if ( Replay::is_date( $reset ) && strcmp( (string) $walk['last_ok'], $reset ) < 0 ) {
					continue; // "Count missed steps from today": not listed (the walk itself is untouched).
				}
				$subject = ( 'broken' === $walk['state'] ? 'broken:' : 'course:' ) . $med;
				$due     = (string) $walk['next_due'];
				$answer  = self::fact( $facts, $clock, $subject, $due );
				if ( null !== $answer && in_array( $answer['verb'], array( 'skip', 'late' ), true ) ) {
					continue; // Answered for this group (another group's answer is never this one's).
				}
				$cands[ $walk['state'] ][] = array(
					'walk'  => $walk,
					'at'    => $at,
					'due'   => $due,
					'over'  => $over,
				);
			}
			foreach ( array( 'broken', 'last_day' ) as $state ) {
				if ( ! $cands[ $state ] ) {
					continue;
				}
				// The line speaks for the group whose missed dose is the earliest — of two on one day, the group entered
				// first (never the order of the tanks: a move between two tanks of one building changes no word, J6).
				$rep = $cands[ $state ][0];
				foreach ( $cands[ $state ] as $cand ) {
					$by = strcmp( (string) $cand['due'], (string) $rep['due'] );
					if ( $by < 0 || ( 0 === $by && self::entered_order( $judged[ $cand['at'] ]['id'] ) < self::entered_order( $judged[ $rep['at'] ]['id'] ) ) ) {
						$rep = $cand;
					}
				}
				$members = array();
				$groups  = array();
				$baths   = array();
				$doses   = array(); // Each group's dose, when they differ.
				$one     = true; // One due day, one water that day, set up for quarantine: "log it now" writes there.
				foreach ( $cands[ $state ] as $cand ) {
					$clock                        = $judged[ $cand['at'] ];
					$members[ $clock['member'] ] = (string) $cand['due'];
					foreach ( $clock['stays'] as $stay_id ) {
						$groups[] = (int) $stay_id;
					}
					foreach ( $clock['groups'] as $stay ) {
						$doses[] = array( $stay, 'broken' === $state ? self::in_run( $cand['walk'] ) + 1 : (int) $cand['walk']['n'] );
					}
					if ( isset( $bath[ $cand['at'] ] ) ) {
						$baths[ $bath[ $cand['at'] ]['now'] ] = true;
					}
					$one = $one && $cand['due'] === $rep['due'];
				}
				// Its groups stood in this water on the day it was due (judged()): when this water's schedule of that day
				// doses it, "log it now" writes here.
				$on       = $judged[ $rep['at'] ]['on'];
				$then     = self::plan_at( $on['option'], $key, (string) $rep['due'] );
				$doses_it = isset( $on['runs'][ $med ] ) || isset( self::runs_of( null !== $then ? $then : $on['waters'][ $key ], $on['option'] )[ $med ] );
				$one      = $one && $doses_it && ! empty( $water['quarantine'] );
				ksort( $baths );
				$subject        = ( 'broken' === $state ? 'broken:' : 'course:' ) . $med;
				$none           = true;
				foreach ( $cands[ $state ] as $cand ) {
					$none = $none && ! isset( $judged[ $cand['at'] ]['on']['runs'][ $med ] );
				}
				$ended          = '';
				foreach ( $cands[ $state ] as $cand ) {
					// Every group of the line finished in a stint before: no next dose is asked of it anywhere.
					$fin   = (string) $judged[ $cand['at'] ]['hist']['finished'];
					$ended = '' !== $fin && ( '' === $ended || strcmp( $fin, $ended ) > 0 ) ? $fin : ( '' === $fin ? 'no' : $ended );
					if ( 'no' === $ended ) {
						break;
					}
				}
				$ended          = 'no' === $ended ? '' : $ended;
				$over           = ! $none && '' === $ended;
				foreach ( $cands[ $state ] as $cand ) {
					$over = $over && ! empty( $cand['over'] ); // Every group of the line is done with this water's run.
				}
				$item           = self::run_item( $water, $med, $info['rule'], $rep['walk'], (string) $rep['due'], $subject, '' !== $ended ? array() : array_keys( $baths ), $none || '' !== $ended || $over, $doses, $ended, $over );
				$item['groups'] = array_values( array_unique( $groups ) );
				$item['members'] = $members;
				$item['log_ok'] = $one;
				$item['at']     = $key;
				$item['at_where'] = (string) $water['label'];
				$items_run[]    = $item;
			}
		}

		// The copper start: groups held from one QT start, judged in one water, that stood in the same water every
		// day since, share one line (under the water they are in now), however long ago.
		$by_start = array();
		foreach ( $held as $clock ) {
			$since_start = array();
			foreach ( $clock['timeline'] as $entry ) {
				if ( strcmp( (string) $entry[0], (string) $clock['copper']['day'] ) > 0 ) {
					$since_start[] = $entry;
				}
			}
			$by_start[ $clock['copper']['day'] . '|' . $clock['copper']['water'] . '|' . self::water_on( $clock['timeline'], $clock['copper']['day'] ) . '|' . md5( serialize( $since_start ) ) ][] = $clock;
		}
		ksort( $by_start );
		$items_held = array();
		foreach ( $by_start as $list ) {
			$stays   = array();
			$ids     = array();
			$members = array();
			$named   = array();
			foreach ( $list as $clock ) {
				foreach ( $clock['groups'] as $stay ) {
					$stays[] = $stay;
				}
				foreach ( $clock['stays'] as $stay_id ) {
					$ids[] = $stay_id;
				}
				$members[] = $clock['member'];
				$named[]   = empty( $clock['groups'][0]['early'] ) && $clock['aliases'] ? (string) $clock['aliases'][0] : $clock['member']; // The same line before and after the check-in (0.46.42).
			}
			sort( $members );
			sort( $named );
			$cs   = $list[0]['copper'];
			$item = self::held_item( $water, (string) $cs['day'], $stays, $ids, $cs, $today, (string) $list[0]['start'], $waters[ $cs['water'] ] ?? $water, $named[0] );
			$item['members']  = $members;
			if ( 'o' === substr( $named[ count( $named ) - 1 ], 0, 1 ) ) {
				$item['sig_text'] = $cs['day'] . '|' . (int) $cs['days'] . '|' . implode( ',', array_unique( $named ) ); // sig(): the check-in changes the names in its words, not the line.
			}
			$item['at']       = (string) $cs['water'];
			$item['timeline'] = $list[0]['timeline'];
			$items_held[]     = $item;
		}

		$held_ids = array();
		foreach ( $held as $clock ) {
			foreach ( $clock['stays'] as $stay_id ) {
				$held_ids[] = (int) $stay_id;
			}
		}

		return array(
			'key'         => $key,
			'label'       => (string) $water['label'],
			'type'        => (string) $water['type'],
			'fence'       => self::fence( $option ),
			'held'        => $held_ids,
			'courses'     => $out_runs,
			'missed'      => array_merge( $items_run, $items_held ),
			'steps'       => $steps_out,
			'shift'       => $shift_out,
			'shift_why'   => $why_out,
			'moves'       => $moves_out,
			'todo_steps'  => $todo_out,
			'extras'      => array_values( $extras_out ),
			'finished'    => $finished_out,
			'clocks'      => $step_clocks,
			'reach'       => $reach,
		);
	}

	/**
	 * The doses a walk counted in the run it is in (pure).
	 *
	 * @param array $walk Courses::run().
	 * @return int
	 */
	private static function in_run( array $walk ) {
		$n = 0;
		foreach ( (array) $walk['counted'] as $row ) {
			if ( (int) $row['run'] === (int) $walk['run_no'] ) {
				$n++;
			}
		}
		return $n;
	}

	/**
	 * The one-day steps missed in the room (pure): what a water's To do
	 * asked on a day and nobody logged — a fact about that water and day
	 * (its key: the water of the DUE day, the step, the day), whoever
	 * stood there. Each group is walked through its own days on the
	 * schedule its water had each day. A fact stays listed until it is
	 * answered or logged, while one of its groups is in quarantine, for
	 * LOOK_BACK days. A judged group stood in one water from its QT start
	 * (judged()): a fact is listed under that water.
	 *
	 * @param array[] $clocks  Every judged clock of the room (water(): 'clocks').
	 * @param array   $waters  Every water.
	 * @param array   $pools   Every water's rows by day.
	 * @param array   $live    answers()['live'].
	 * @param array   $option  normalize_option().
	 * @param string  $today   Site date.
	 * @param string  $look_back today − LOOK_BACK.
	 * @param float   $floor   Copper floor.
	 * @return array<string, array[]> listing water => items.
	 */
	private static function step_lines( array $clocks, array $waters, array $pools, array $live, array $option, $today, $look_back, $floor ) {
		$judge = array();
		// What a water's To do asked on a day: its schedule THAT day (the plan log), as the shift then moved it.
		$get   = static function ( array $meta, $shift, $with_cu, array $option ) use ( &$judge ) {
			$k = (string) ( $meta['sig'] ?? md5( serialize( $meta['steps'] ) ) ) . '|' . (int) $shift . '|' . ( $with_cu ? 1 : 0 );
			if ( ! isset( $judge[ $k ] ) ) {
				$steps = (array) $meta['steps'];
				$cu    = self::copper_start_step( $steps, (string) $meta['area'] );
				$list  = array();
				foreach ( self::effective_steps( $steps, array_keys( self::runs_of( $meta, $option ) ), max( 0, (int) $shift ), Line_Dates::move_day( $steps ) ) as $step ) {
					if ( 'feed' === (string) ( $step['kind'] ?? '' ) || self::is_move_step( $step ) || ( ! $with_cu && null !== $cu && $step === $cu ) ) {
						continue;
					}
					$list[] = $step;
				}
				$judge[ $k ] = $list;
			}
			return $judge[ $k ];
		};
		$candidate = array();
		$days_on   = array();
		foreach ( $clocks as $clock ) {
			$option = $clock['on']['option']; // The plan log and the schedules on this group's own days (read_for()).
			$waters = $clock['on']['waters'];
			for ( $date = self::latest( array( $clock['start'], $look_back ) ); '' !== $date && strcmp( $date, $today ) < 0; $date = Replay::add_days( $date, 1 ) ) {
				if ( '' !== (string) ( $clock['finished'] ?? '' ) && strcmp( $date, (string) $clock['finished'] ) > 0 ) {
					break; // Its bath and move day came with every run finished: nothing after it is judged.
				}
				// A judged group stood in one water from its QT start (judged()): no day of it is a move day.
				$v     = self::water_on( $clock['timeline'], $date );
				$start = (string) $clock['start'];
				$eve   = Replay::add_days( $date, -1 );
				if ( ! isset( $waters[ $v ] ) || empty( $waters[ $v ]['quarantine'] ) ) {
					continue;
				}
				$meta = self::plan_at( $option, $v, $date );
				$meta = null !== $meta ? $meta : $waters[ $v ];
				if ( empty( $meta['quarantine'] ) ) {
					continue;
				}
				$alert = self::latest( array( self::fence( $option ), $clock['personal'], $clock['answered_on'], $start ) );
				if ( strcmp( $date, $alert ) < 0 ) {
					continue;
				}
				$stood = array_map( 'intval', $clock['stays'] ); // The fact is about the groups that stood in that water that day.
				$dn                            = (int) Replay::day_number( $start, $date );
				$days_on[ $v ][ $date ][ $dn ] = true;
				// The finish shift of a water's plan on a day: the shift of the stint of that water and day (a stint before
				// the one it is in now); else a finished group's finish day stays the day it finished (the difference to
				// that plan's own end); else the one it has now.
				$fin      = Replay::is_date( $clock['fin_day'] ?? null ) ? (string) $clock['fin_day'] : (string) ( $clock['finished'] ?? '' );
				$shift_on = static function ( array $plan, $water, $day ) use ( $clock, $start, $fin ) {
					$days = (int) $clock['shift'];
					$end  = self::end_day( (array) $plan['steps'] );
					if ( Replay::is_date( $fin ) && $end > 0 ) {
						$days = Courses::apart( Replay::add_days( $start, $end - 1 ), $fin );
					}
					foreach ( (array) ( $clock['shifts'] ?? array() ) as $stint ) {
						if ( (string) $water === (string) $stint[3] && strcmp( (string) $stint[0], (string) $day ) <= 0 && strcmp( (string) $day, (string) $stint[1] ) < 0 ) {
							$days = (int) $stint[2]; // A stint before the one it is in: its own shift then.
						}
					}
					return $days;
				};
				$days  = $shift_on( $meta, $v, $date );
				$items = self::day_items( $get( $meta, $days, ! empty( $clock['cu_judged'] ), $option ), $dn, (string) $meta['area'], $pools[ $v ][ $date ] ?? array(), $date );
				// A schedule's change day: only what the To do of the morning showed is a fact, and only a step the
				// schedule of the evening asked as well (the To do never showed the other ones after the change). A
				// change day is judged on the new schedule (its day belongs to it), against the morning's (saved
				// before or after the To do was drawn: either may have been shown).
				$also  = array(); // [ plan, water, the day its shift is read on, its rows of the day ]
				$other = self::plan_at( $option, $v, $eve );
				if ( null !== $other && (string) $other['sig'] !== (string) ( $meta['sig'] ?? '' ) ) {
					$also[] = array( $other, $v, $eve, array() );
				}
				// The day's other schedules (one before the To do was drawn and gone by the evening, also back to the
				// one the day began with): the To do may have been drawn on any of them.
				foreach ( self::day_schedules( $option, $v, $date ) as $sig ) {
					if ( $sig !== (string) ( $meta['sig'] ?? '' ) && ( null === $other || $sig !== (string) $other['sig'] ) && is_array( $option['bodies'][ $sig ] ?? null ) ) {
						$also[] = array( $option['bodies'][ $sig ] + array( 'sig' => $sig ), $v, $date, array() );
					}
				}
				foreach ( $also as $one ) {
					$asked = ! is_array( $one[0] ) || empty( $one[0]['quarantine'] ) ? array() : self::day_items( $get( $one[0], $shift_on( $one[0], $one[1], $one[2] ), ! empty( $clock['cu_judged'] ), $option ), $dn, (string) $one[0]['area'], $one[3], $date );
					$items = array_intersect_key( $items, $asked );
					foreach ( $items as $item_key => $item ) {
						$items[ $item_key ]['done'] = ! empty( $item['done'] ) || ! empty( $asked[ $item_key ]['done'] );
					}
				}
				foreach ( $items as $item_key => $item ) {
					if ( $item['done'] ) {
						continue;
					}
					$id = $v . '|' . $item_key . '|' . $date;
					if ( ! isset( $candidate[ $id ] ) ) {
						$candidate[ $id ] = array(
							'at'     => $v,
							'key'    => $item_key,
							'date'   => $date,
							'item'   => $item,
							'days'   => array(),
							'groups' => array(),
						);
					}
					$candidate[ $id ]['days'][ $dn ] = true;
					foreach ( $stood as $stay_id ) {
						$candidate[ $id ]['groups'][] = (int) $stay_id;
					}
				}
			}
		}
		uasort(
			$candidate,
			static function ( $a, $b ) {
				$c = strcmp( $a['date'], $b['date'] );
				return 0 !== $c ? $c : strcmp( $a['at'] . '|' . $a['key'], $b['at'] . '|' . $b['key'] );
			}
		);
		$out = array();
		foreach ( $candidate as $c ) {
			$v       = $c['at'];
			$date    = $c['date'];
			$item    = $c['item'];
			$subject = $c['key'];
			if ( isset( $live[ $v . '|' . $subject . '|' . $date ] ) && in_array( $live[ $v . '|' . $subject . '|' . $date ]['verb'], array( 'skip', 'late' ), true ) ) {
				continue;
			}
			$kind = 'step';
			if ( Protocol::is_copper_test( $item['step'] ) ) {
				$kind = 'copper_test';
			} elseif ( 'dose' === $item['kind'] && 'copper' === Protocol::medication_key( $item['label'] ) && ! Todo::combo( $item['label'] ) ) {
				$kind = 'copper_step';
				if ( self::back_at_level( $pools[ $v ] ?? array(), $date, $today, $floor, (float) Dose::step_level( (string) $item['label'] ) ) ) {
					continue; // A reading at the level that day, or at the floor or above since: nothing to answer.
				}
			}
			$days = array_keys( $c['days'] );
			$all  = array_keys( $days_on[ $v ][ $date ] ?? array() );
			sort( $days );
			sort( $all );
			$for = count( $all ) > 1 && $days !== $all ? Todo::days_text( $days, ' group' ) : '';
			// Listed in its own water: its groups stood there from their QT start (judged()) and stand there now.
			$out[ $v ][] = self::step_item( $waters[ $v ], $kind, $subject, $item['label'], $date, $for, array_values( array_unique( $c['groups'] ) ) ) + array( 'step_kind' => (string) $item['kind'] );
		}
		return $out;
	}

	/**
	 * The answer given for a clock about a subject and a day (pure): its own,
	 * else one given in the same water under another name of the same fish
	 * (0.46.42): for their fish order while they were not checked in yet —
	 * or, after the Undo of a check-in, for the group they were.
	 *
	 * @param array  $facts   answers()['facts'].
	 * @param array  $clock   A clock (member, aliases, water).
	 * @param string $subject Subject.
	 * @param string $due     Y-m-d.
	 * @return array|null
	 */
	private static function fact( array $facts, array $clock, $subject, $due ) {
		$own = $facts[ $clock['member'] . '|' . $subject . '|' . $due ] ?? null;
		foreach ( null === $own ? (array) ( $clock['aliases'] ?? array() ) : array() as $name ) {
			$answer = $facts[ $name . '|' . $subject . '|' . $due ] ?? null;
			if ( null !== $answer && (string) $answer['water'] === (string) $clock['water'] ) {
				return $answer;
			}
		}
		return $own;
	}

	/**
	 * The order groups are named in (pure): the group entered first first; the
	 * fish not checked in yet (an id below 0) after every group.
	 *
	 * @param int $id Group id.
	 * @return int
	 */
	private static function entered_order( $id ) {
		return (int) $id < 0 ? PHP_INT_MAX : (int) $id;
	}

	/**
	 * Whether a group's quarantine has started (pure): null when it has,
	 * else what holds it (copper_start() and the water / day it was judged
	 * in, the level) — or, state 'answered', the day an answer ended its
	 * hold; state 'old', a QT start older than the log is read (judged
	 * for nothing).
	 *
	 * A QT start before the install day has started (nothing else is ever
	 * taken as started: a schedule change, the day it was typed in). An
	 * answer to the copper start ("QT starts today", "copper went in on
	 * …", "it went in on the start day — log it now", "the water already
	 * had copper") is the record for that group and that QT start: it is
	 * not held again, whether or not a copper row exists, however it
	 * moves. Else the day judged is the QT start, in every quarantine water
	 * the group stood in that day (the morning's and the evening's on a move
	 * day) — and only those: no rows there is no copper. A group that stood
	 * in no quarantine water that day (the Clean Room) is judged on the
	 * first day on or after its QT start that it did. The 30-day look-back
	 * never applies: a held group stays held, and listed.
	 *
	 * @param array  $clock  A clock (member, start, timeline).
	 * @param array  $waters Every water (key => steps, area, template, runs_default, quarantine).
	 * @param array  $pools  Every water's rows by day.
	 * @param array  $facts  answers()['facts'].
	 * @param array  $option normalize_option().
	 * @param string $today  Site date.
	 * @return array|null copper_start() + water, day, level, there; or { state: answered, on } / { state: old }.
	 */
	private static function start_check( array $clock, array $waters, array $pools, array $facts, array $option, $today ) {
		$start = (string) $clock['start'];
		if ( Replay::is_date( $option['since'] ) && strcmp( $start, (string) $option['since'] ) < 0 ) {
			return null;
		}
		if ( strcmp( $start, Replay::add_days( (string) $today, -self::READ_FLOOR ) ) < 0 ) {
			return array( 'state' => 'old' );
		}
		$answer = self::fact( $facts, $clock, self::COPPER_START, $start );
		if ( null !== $answer && in_array( $answer['verb'], array( 'hadcu', 'started' ), true ) ) {
			return array(
				'state' => 'answered',
				'on'    => (string) $answer['day'],
				'verb'  => (string) $answer['verb'],
			);
		}
		$day   = '';
		$there = array();
		$plans = array(); // water => its schedule on that day (the plan log)
		for ( $date = $start; strcmp( $date, (string) $today ) <= 0; $date = Replay::add_days( $date, 1 ) ) {
			foreach ( self::waters_on( $clock['timeline'], $date ) as $w ) {
				if ( ! isset( $waters[ $w ] ) ) {
					continue;
				}
				$then = self::plan_at( $option, $w, $date );
				$then = null !== $then ? $then : $waters[ $w ];
				if ( ! empty( $then['quarantine'] ) ) {
					$there[]     = $w;
					$plans[ $w ] = $then;
				}
			}
			if ( $there ) {
				$day = $date;
				break;
			}
		}
		if ( '' === $day ) {
			return null;
		}
		// Judged on the schedule the water of that day had THAT day — never the water it stands in now, never a
		// schedule that came later: the one it ended the day in when that one starts with copper, else the
		// morning's that does. None does: it has started.
		$judge = '';
		$step  = null;
		foreach ( $there as $w ) {
			$cu = self::copper_start_step( (array) $plans[ $w ]['steps'], (string) $plans[ $w ]['area'] );
			if ( null !== $cu ) {
				$judge = (string) $w;
				$step  = $cu;
			}
		}
		if ( null === $step ) {
			return null; // Its schedule there starts without copper.
		}
		$level = (float) Dose::step_level( (string) $step['label'] );
		$rows  = array();
		foreach ( $there as $w ) {
			foreach ( $pools[ $w ] ?? array() as $date => $list ) {
				foreach ( $list as $row ) {
					$rows[ (string) $date ][] = $row;
				}
			}
		}
		$cs = self::copper_start( array( 'start' => $day ), $rows, $level, $today );
		if ( 'held' !== $cs['state'] ) {
			// Started — but when every entry that says copper went in on that day was made later, the To do of the days
			// between held the group (feeding only): those days are judged for nothing, as after an answer that ended
			// a hold (FUZZ-5 TB: the answer that logged it taken back, the row still there).
			$entered = '';
			foreach ( 'ok' === $cs['state'] && $cs['went_in'] === $day ? ( $rows[ $day ] ?? array() ) : array() as $row ) {
				if ( self::copper_in( array( $row ), $level ) ) {
					$at = (string) ( $row['entered_day'] ?? '' );
					if ( '' === $at || strcmp( $at, $day ) <= 0 ) {
						return null; // In the log on its day.
					}
					$entered = '' === $entered || strcmp( $at, $entered ) < 0 ? $at : $entered;
				}
			}
			return '' !== $entered && strcmp( $entered, Replay::add_days( $day, 1 ) ) > 0 ? array(
				'state' => 'answered',
				'on'    => $entered,
				'verb'  => 'entered',
			) : null;
		}
		return $cs + array(
			'water' => $judge,
			'day'   => $day,
			'level' => $level,
			'there' => $there,
		);
	}

	/**
	 * Only the feeding steps of a schedule (what a held group still has).
	 *
	 * @param array[] $steps Schedule.
	 * @return array[]
	 */
	public static function feed_only( array $steps ) {
		$out = array();
		foreach ( $steps as $step ) {
			if ( 'feed' === (string) ( $step['kind'] ?? '' ) ) {
				$out[] = $step;
			}
		}
		return $out;
	}

	/**
	 * The steps a group's To do runs TODAY (pure): the schedule in its own
	 * order, each step as it runs now (effective_steps(): the finish and
	 * what follows it later by the shift), and in the place of a run
	 * medication's steps the doses the run asks for today — the dose due
	 * (on its day, or late on the last day it holds, or the first of a new
	 * run), a dose already given today, an extra on its day. Each is a
	 * one-day step on today's day number with the label the schedule gives
	 * that dose ("…2" for the second of two) and its note. When the run
	 * keeps to the plan, these are exactly the steps of the plan for today
	 * (same label, same note, same place): the list reads as before. Only
	 * a run that is late, broken or moved adds a few words before the note.
	 *
	 * @param array[] $steps    The schedule (the water's).
	 * @param array   $runs     med => { rule, plan } (plans that fit).
	 * @param array   $walks    med => Courses::run() of this group (with the finish).
	 * @param string  $start    The group's day 1.
	 * @param string  $today    Site date.
	 * @param int     $shift    Days the finish moved.
	 * @param int     $move_day Line_Dates::move_day() of the schedule.
	 * @param string  $water    Water key (the answers).
	 * @param array   $live     answers()['live'].
	 * @return array[]
	 */
	public static function today_steps( array $steps, array $runs, array $walks, $start, $today, $shift, $move_day, $water = '', array $live = array() ) {
		$dn    = (int) Replay::day_number( (string) $start, (string) $today );
		$lines = array();
		foreach ( $runs as $med => $run ) {
			$walk = $walks[ $med ] ?? null;
			if ( null === $walk ) {
				continue;
			}
			foreach ( self::run_lines_today( (string) $med, $run['rule'], $run['plan'], $walk, (string) $start, (string) $today, (string) $water, $live ) as $line ) {
				$lines[ (string) $med ][ $line['label'] ] = $line;
			}
		}
		$out  = array();
		$seen = array();
		foreach ( $steps as $step ) {
			$med = null;
			foreach ( array_keys( $runs ) as $key ) {
				if ( Courses::names_only( $step, (string) $key ) ) {
					$med = (string) $key;
					break;
				}
			}
			if ( null === $med ) {
				$moved = self::effective_steps( array( $step ), array(), $shift, $move_day );
				$moved = $moved[0];
				if ( $shift > 0 && self::is_move_step( $step ) ) {
					$planned       = Replay::add_days( (string) $start, (int) ( $step['day'] ?? 1 ) - 1 );
					$words         = sprintf( /* translators: %s: date */ __( 'Planned for %s; it waits for the late medication run.', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $planned ) );
					$moved['note'] = '' !== trim( (string) ( $step['note'] ?? '' ) ) ? $words . ' ' . (string) $step['note'] : $words;
				}
				$out[] = $moved;
				continue;
			}
			$label = (string) ( $step['label'] ?? '' );
			if ( isset( $seen[ $med . '|' . $label ] ) || ! isset( $lines[ $med ][ $label ] ) ) {
				continue;
			}
			$seen[ $med . '|' . $label ] = true;
			$line          = $lines[ $med ][ $label ];
			$one           = $step;
			$one['day']    = $dn;
			$one['every']  = 0;
			$one['until']  = null;
			if ( '' !== $line['words'] ) {
				$one['note'] = '' !== trim( (string) ( $step['note'] ?? '' ) ) ? $line['words'] . ' ' . (string) $step['note'] : $line['words'];
			}
			$out[] = $one;
		}
		return $out;
	}

	/**
	 * The lines one run puts on today's list for a group (pure): label (the
	 * schedule's label of that dose) and words ('' when the run keeps to
	 * the plan).
	 *
	 * @param string $med   Medication key.
	 * @param array  $rule  Courses::rule().
	 * @param array  $plan  Courses::plan().
	 * @param array  $walk  Courses::run() (with the finish).
	 * @param string $start Day 1.
	 * @param string $today Site date.
	 * @param string $water Water key.
	 * @param array  $live  answers()['live'].
	 * @return array[] { label, words, n, kind: dose|extra }
	 */
	public static function run_lines_today( $med, array $rule, array $plan, array $walk, $start, $today, $water = '', array $live = array() ) {
		$labels = array_values( (array) ( $plan['labels'] ?? array() ) );
		$days   = array_values( (array) ( $plan['days'] ?? array() ) );
		$needed = (int) $walk['needed'];
		if ( ! $labels ) {
			return array();
		}
		$label_of = static function ( $index ) use ( $labels ) {
			return $labels[ max( 0, min( count( $labels ) - 1, (int) $index ) ) ];
		};
		$planned_on = static function ( $index ) use ( $days, $start ) {
			return isset( $days[ $index ] ) ? Replay::add_days( (string) $start, (int) $days[ $index ] - 1 ) : '';
		};
		$behind = (int) $walk['shift'] > 0;
		$name   = Protocol::medication_label( $med );
		$name   = '' !== $name ? $name : (string) $med;
		$out    = array();

		// A dose of the run already given today: its line stands (done by that dose).
		$in_run = array();
		foreach ( (array) $walk['counted'] as $row ) {
			$in_run[ (int) $row['run'] ] = ( $in_run[ (int) $row['run'] ] ?? 0 ) + 1;
			if ( (string) $row['date'] !== (string) $today ) {
				continue;
			}
			$k     = $in_run[ (int) $row['run'] ];
			$plain = 1 === (int) $row['run'] && ( $planned_on( $k - 1 ) === (string) $today || ! $behind );
			$out[] = array(
				'label' => $label_of( $k - 1 ),
				'words' => $plain ? '' : ( ! empty( $row['late'] ) && 1 === (int) $row['run'] && '' !== $planned_on( $k - 1 )
					/* translators: 1: dose number, 2: doses in a run, 3: date */
					? sprintf( __( 'Dose %1$d of %2$d, given late (planned %3$s): the doses after it move one day later.', 'fishotel-misc-plugin' ), $k, $needed, \FisHotel\Misc\Dates::us( $planned_on( $k - 1 ) ) )
					: self::dose_words( $name, $k, $needed, (int) $row['run'], $planned_on( $k - 1 ), $walk, $planned_on( 0 ) ) ),
				'n'     => $k,
				'kind'  => 'dose',
			);
		}
		if ( 'done' !== $walk['state'] && ! $out ) {
			$n = (int) $walk['n'];
			if ( 'due' === $walk['state'] || 'last_day' === $walk['state'] || 'broken' === $walk['state'] ) {
				$words = '';
				if ( 'last_day' === $walk['state'] && empty( $rule['late_red'] ) && '' !== (string) $walk['last'] ) {
					// A rule whose late dose is not red (the fluke treatment's day 7): its last day is fine, not late.
					/* translators: 1: dose number, 2: doses in a run, 3: days after the dose before */
					$words = sprintf( __( 'Dose %1$d of %2$d: today is day %3$d, the last day that still counts.', 'fishotel-misc-plugin' ), $n, $needed, (int) Replay::day_number( (string) $walk['last'], (string) $today ) - 1 );
				} elseif ( 'last_day' === $walk['state'] ) {
					/* translators: 1: dose number, 2: doses in a run, 3: date */
					$words = sprintf( __( 'Dose %1$d of %2$d was due %3$s: today is the last day this run holds.', 'fishotel-misc-plugin' ), $n, $needed, \FisHotel\Misc\Dates::us( (string) $walk['next_due'] ) );
				} elseif ( 'broken' === $walk['state'] && '' !== (string) $walk['last'] && self::last_assumed( $walk ) ) {
					// Its last dose was only taken as given (before the install day or a schedule change): no day named.
					/* translators: %d: doses in a run */
					$words = sprintf( __( 'New run, dose 1 of %d (no dose is logged for this run).', 'fishotel-misc-plugin' ), $needed );
				} elseif ( 'broken' === $walk['state'] && '' !== (string) $walk['last'] ) {
					/* translators: 1: doses in a run, 2: date */
					$words = sprintf( __( 'New run, dose 1 of %1$d (no dose since %2$s).', 'fishotel-misc-plugin' ), $needed, \FisHotel\Misc\Dates::us( (string) $walk['last'] ) );
				} elseif ( 'broken' === $walk['state'] ) {
					/* translators: 1: doses in a run, 2: date */
					$words = sprintf( __( 'Dose 1 of %1$d, late (it was due %2$s): this dose starts the run.', 'fishotel-misc-plugin' ), $needed, \FisHotel\Misc\Dates::us( (string) $walk['next_due'] ) );
				} elseif ( (int) $walk['run_no'] > 1 || $planned_on( $n - 1 ) !== (string) $today ) {
					$words = $behind || (int) $walk['run_no'] > 1 ? self::dose_words( $name, $n, $needed, (int) $walk['run_no'], $planned_on( $n - 1 ), $walk, $planned_on( 0 ) ) : '';
				}
				$out[] = array(
					'label' => $label_of( 'broken' === $walk['state'] ? 0 : $n - 1 ),
					'words' => $words,
					'n'     => 'broken' === $walk['state'] ? 1 : $n,
					'kind'  => 'dose',
				);
			}
		}
		if ( 'done' === $walk['state'] && ! $out ) {
			$planned_extras = max( 0, (int) ( $plan['planned_extras'] ?? 0 ) );
			foreach ( (array) $walk['extras'] as $j => $extra ) {
				if ( (string) $extra['date'] !== (string) $today ) {
					continue;
				}
				$answer = $live[ $water . '|course:' . $med . '|' . $today ] ?? null;
				if ( empty( $extra['given'] ) && null !== $answer && 'noextra' === $answer['verb'] ) {
					continue; // "No extra dose" was answered for this day.
				}
				if ( 'planned' === $extra['kind'] ) {
					$plain = $planned_on( $needed + (int) $j ) === (string) $today || ! $behind;
					$out[] = array(
						'label' => $label_of( $needed + (int) $j ),
						/* translators: %d: dose number */
						'words' => $plain ? '' : sprintf( __( 'The planned extra (dose %d), not part of the run; optional.', 'fishotel-misc-plugin' ), $needed + (int) $j + 1 ),
						'n'     => $needed + (int) $j + 1,
						'kind'  => 'extra',
					);
				} else {
					$late  = (array) $walk['late'];
					$out[] = array(
						'label' => $label_of( count( $labels ) - 1 ),
						/* translators: %s: date */
						'words' => sprintf( __( 'One extra dose today, because of the late dose on %s; optional.', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( (string) ( $late ? end( $late ) : $today ) ) ),
						'n'     => $needed + $planned_extras + 1,
						'kind'  => 'extra',
					);
				}
				break;
			}
		}
		// One line per label (a run never asks the same dose twice in a day).
		$by = array();
		foreach ( $out as $line ) {
			if ( ! isset( $by[ $line['label'] ] ) ) {
				$by[ $line['label'] ] = $line;
			}
		}
		return array_values( $by );
	}

	/**
	 * "Dose 4 of 5 (planned 12-08-26; the run moved after a late dose)." /
	 * "Dose 2 of 5 (planned 12-04-26; this run began on 12-08-26)." / "Dose 2 of 5 of the new run."
	 *
	 * @param string $name    Medication name.
	 * @param int    $n       Dose number.
	 * @param int    $needed  Doses in a run.
	 * @param int    $run_no  Which run.
	 * @param string $planned The plan's day of that dose ('' = none).
	 * @param array  $walk    Courses::run() (the reason: a late dose, or a run that began later).
	 * @param string $first_planned The plan's day of its first dose.
	 * @return string
	 */
	private static function dose_words( $name, $n, $needed, $run_no, $planned, array $walk = array(), $first_planned = '' ) {
		unset( $name );
		if ( (int) $run_no > 1 || '' === (string) $planned ) {
			/* translators: 1: dose number, 2: doses in a run */
			return sprintf( __( 'Dose %1$d of %2$d of the new run.', 'fishotel-misc-plugin' ), (int) $n, (int) $needed );
		}
		// The true reason it is not on its planned day: a dose logged late, or a run that began later than the plan's
		// first day (the fish came into this water, or this schedule came in force, or they joined the water's days).
		$counted = (array) ( $walk['counted'] ?? array() );
		$due     = self::latest( array( (string) ( $walk['first'] ?? '' ), (string) ( $walk['join'] ?? '' ) ) );
		$due     = '' !== $due ? $due : (string) $first_planned;
		$late    = ! empty( $walk['late'] ) || ( $counted && 'logged' === (string) $counted[0]['how'] && '' !== $due && strcmp( (string) ( $counted[0]['was'] ?? $counted[0]['date'] ), $due ) > 0 );
		if ( $late || ! $walk ) {
			/* translators: 1: dose number, 2: doses in a run, 3: date */
			return sprintf( __( 'Dose %1$d of %2$d (planned %3$s; the run moved after a late dose).', 'fishotel-misc-plugin' ), (int) $n, (int) $needed, \FisHotel\Misc\Dates::us( (string) $planned ) );
		}
		$began = $counted ? (string) $counted[0]['date'] : $due;
		if ( '' !== $began && '' !== (string) $first_planned && $began !== (string) $first_planned ) {
			/* translators: 1: dose number, 2: doses in a run, 3: date, 4: date */
			return sprintf( __( 'Dose %1$d of %2$d (planned %3$s; this run began on %4$s).', 'fishotel-misc-plugin' ), (int) $n, (int) $needed, \FisHotel\Misc\Dates::us( (string) $planned ), \FisHotel\Misc\Dates::us( $began ) );
		}
		/* translators: 1: dose number, 2: doses in a run, 3: date */
		return sprintf( __( 'Dose %1$d of %2$d (planned %3$s).', 'fishotel-misc-plugin' ), (int) $n, (int) $needed, \FisHotel\Misc\Dates::us( (string) $planned ) );
	}

	/**
	 * Whether a walk's last counted dose was only taken as given (pure):
	 * a plan dose before the assumption line — the install day or a
	 * schedule change — that no row shows. Its day is never named as a
	 * dose given ("no dose since <that day>").
	 *
	 * @param array $walk Courses::run().
	 * @return bool
	 */
	private static function last_assumed( array $walk ) {
		$counted = (array) ( $walk['counted'] ?? array() );
		$last    = $counted ? $counted[ count( $counted ) - 1 ] : null;
		return null !== $last && 'assumed' === (string) ( $last['how'] ?? '' ) && (string) $last['date'] === (string) ( $walk['last'] ?? '' );
	}

	/**
	 * The join day a walk was made with ('' none): the due day of its first
	 * dose when no dose of its own came before the water's.
	 *
	 * @param array $walk Courses::run().
	 * @return string
	 */
	private static function join_of( array $walk ) {
		return (string) ( $walk['join'] ?? '' );
	}

	/**
	 * Whether a copper step needs no answer: a copper reading at the step's
	 * level was logged in the water on its day, or one at or above the
	 * floor after it (up to today).
	 *
	 * @param array  $pool  Rows by day.
	 * @param string $after Y-m-d (the step's day).
	 * @param string $today Site date.
	 * @param float  $floor Floor.
	 * @param float  $level The step's level (0 = none).
	 * @return bool
	 */
	private static function back_at_level( array $pool, $after, $today, $floor, $level = 0.0 ) {
		foreach ( $pool as $date => $rows ) {
			$cmp = strcmp( (string) $date, (string) $after );
			if ( $cmp < 0 || ( 0 === $cmp && (float) $level <= 0 ) || strcmp( (string) $date, (string) $today ) > 0 ) {
				continue;
			}
			foreach ( $rows as $row ) {
				if ( 'copper' !== (string) ( $row['kind'] ?? '' ) || ! isset( $row['value'] ) || ! is_numeric( $row['value'] ) ) {
					continue;
				}
				if ( 0 === $cmp ? (float) $row['value'] + 0.0001 >= (float) $level : 'ok' === Protocol::copper_state( (float) $row['value'], $floor ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * A one-day step item.
	 *
	 * @param array  $water   Water.
	 * @param string $kind    step|copper_step|copper_test.
	 * @param string $subject Step key.
	 * @param string $label   Step label.
	 * @param string $date    Due day.
	 * @param string $for     "day 4 group" ('' = every group).
	 * @param int[]  $groups  Stay ids.
	 * @return array
	 */
	private static function step_item( array $water, $kind, $subject, $label, $date, $for, array $groups ) {
		$where = (string) $water['label'];
		if ( 'copper_test' === $kind ) {
			/* translators: 1: water, 2: date */
			$text = sprintf( __( '%1$s · No copper reading on %2$s.', 'fishotel-misc-plugin' ), $where, \FisHotel\Misc\Dates::us( $date ) );
		} else {
			/* translators: 1: water, 2: step, 3: date */
			$text = sprintf( __( '%1$s · %2$s was due %3$s and is not logged.', 'fishotel-misc-plugin' ), $where, $label, \FisHotel\Misc\Dates::us( $date ) );
			if ( 'copper_step' === $kind ) {
				$text .= ' ' . __( 'Copper does not move the schedule: dose it back up.', 'fishotel-misc-plugin' );
			}
		}
		if ( '' !== $for ) {
			$text = rtrim( $text, '.' ) . ' — ' . sprintf( /* translators: %s: "day 4 group" */ __( 'for the %s', 'fishotel-misc-plugin' ), $for ) . '.';
		}
		return array(
			'id'      => $water['key'] . '|' . $subject . '|' . $date,
			'water'   => (string) $water['key'],
			'at'      => (string) $water['key'],
			'at_where' => $where,
			'where'   => $where,
			'kind'    => (string) $kind,
			'subject' => (string) $subject,
			'due'     => (string) $date,
			'step'    => (string) $label,
			'for'     => (string) $for,
			'groups'  => $groups,
			'text'    => $text,
		);
	}

	/**
	 * "every other day" / "every 3 days" / "6 to 7 days apart".
	 *
	 * @param int $gap   Days apart.
	 * @param int $slack The most days apart that still holds.
	 * @return string
	 */
	private static function every_words( $gap, $slack = 0 ) {
		if ( (int) $gap > 2 && (int) $slack > (int) $gap ) {
			/* translators: 1: days, 2: days */
			return sprintf( __( '%1$d to %2$d days apart', 'fishotel-misc-plugin' ), (int) $gap, (int) $slack );
		}
		if ( 1 === (int) $gap ) {
			return __( 'daily', 'fishotel-misc-plugin' );
		}
		if ( 2 === (int) $gap ) {
			return __( 'every other day', 'fishotel-misc-plugin' );
		}
		/* translators: %d: days */
		return sprintf( __( 'every %d days', 'fishotel-misc-plugin' ), (int) $gap );
	}

	/**
	 * A run item: a late dose on its last day, or a broken run.
	 *
	 * @param array  $water Water.
	 * @param string $med   Medication key.
	 * @param array  $rule  Courses::rule().
	 * @param array  $walk  Courses::run().
	 * @param string $due     The due day it is about.
	 * @param string $subject 'course:<med>' (a dose on its last day) or 'broken:<med>' (the run broke): two lines.
	 * @param string[] $baths  The bath and move days now in force for its groups (a shift; [] = as planned).
	 * @param bool        $none_here Whether no next dose of it is asked here: the schedule of this water (as
	 *                            it is now) has no run of it. The line
	 *                            is about a stint before.
	 * @param array[]  $doses  [ [ group, its dose ], … ] of every group of the line (named when they differ).
	 * @param string   $ended  The day its groups finished in a stint before ('' = they did not): nothing
	 *                         more of the run is asked of them.
	 * @param bool     $over   This water's schedule has the run, but it is done for its groups (their
	 *                         schedule came back on a day they reached a bath and move day): the line ends
	 *                         "<water> asks nothing more of this run.".
	 * @return array
	 */
	private static function run_item( array $water, $med, array $rule, array $walk, $due, $subject = '', array $baths = array(), $none_here = false, array $doses = array(), $ended = '', $over = false ) {
		$subject = '' !== (string) $subject ? (string) $subject : 'course:' . $med;
		$where  = (string) $water['label'];
		$label  = Protocol::medication_label( $med );
		$label  = '' !== $label ? $label : (string) $med;
		$needed = (int) $walk['needed'];
		$in_run = 0;
		foreach ( $walk['counted'] as $row ) {
			if ( (int) $row['run'] === (int) $walk['run_no'] ) {
				$in_run++;
			}
		}
		// The day the line names, as the short texts name it too (Board, Today, the phone's strip): '' = none.
		$shown   = array( (string) $due, \FisHotel\Misc\Dates::us( $due ) );
		$numbers = array();
		foreach ( $doses as $one ) {
			$numbers[ (int) $one[1] ] = true;
		}
		$mixed = count( $numbers ) > 1; // Groups at different doses: no one dose number in the sentence.
		/* translators: %d: dose number */
		$which = $mixed ? __( 'the next dose', 'fishotel-misc-plugin' ) : sprintf( __( 'dose %d', 'fishotel-misc-plugin' ), $in_run + 1 );
		// (A judged group stood in this water from its QT start, judged(): the dose was due here.)
		$on    = \FisHotel\Misc\Dates::us( $due );
		$named = $label;
		if ( 'last_day' === $walk['state'] ) {
			// The doses after it move one day later only when there are doses after it.
			$moves = (int) $walk['n'] < $needed ? ' ' . __( 'Today is the last day this run holds; the doses after it move one day later.', 'fishotel-misc-plugin' ) : ' ' . __( 'Today is the last day this run holds.', 'fishotel-misc-plugin' );
			$text = $mixed
				/* translators: 1: water, 2: medication, 3: date */
				? sprintf( __( '%1$s · %2$s was due %3$s and is not logged.', 'fishotel-misc-plugin' ), $where, $label, $on ) . $moves
				/* translators: 1: water, 2: medication, 3: dose number, 4: doses in a run, 5: date */
				: sprintf( __( '%1$s · %2$s dose %3$d of %4$d was due %5$s and is not logged.', 'fishotel-misc-plugin' ), $where, $label, (int) $walk['n'], $needed, $on ) . $moves;
		} elseif ( '' === (string) $walk['last'] ) {
			/* translators: 1: water, 2: medication, 3: doses in a run, 4: date, 5: doses after the first, 6: "every other day" */
			$text = sprintf( __( '%1$s · %2$s dose 1 of %3$d was due %4$s and is not logged. The next dose starts the run: it and %5$d more, %6$s.', 'fishotel-misc-plugin' ), $where, $label, $needed, $on, $needed - 1, self::every_words( (int) $rule['gap'], (int) $rule['slack'] ) );
		} elseif ( empty( $rule['late_red'] ) && self::last_assumed( $walk ) ) {
			// The dose before was only taken as given: the day it is due by, and no day of a dose that is not logged.
			$by    = Replay::add_days( (string) $walk['last'], (int) $rule['slack'] );
			/* translators: 1: water, 2: medication, 3: "dose 2" (or "the next dose"), 4: last day it held, 5: gap, 6: slack */
			$text  = sprintf( __( '%1$s · %2$s: %3$s was due by %4$s; no dose is logged for this run. The next dose counts as a new first dose; another follows %5$d to %6$d days after it.', 'fishotel-misc-plugin' ), $where, $named, $which, \FisHotel\Misc\Dates::us( $by ), (int) $rule['gap'], (int) $rule['slack'] );
			/* translators: %s: date */
			$shown = array( $by, sprintf( __( 'due by %s', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $by ) ) );
		} elseif ( empty( $rule['late_red'] ) ) {
			/* translators: 1: water, 2: medication, 3: "dose 2" (or "the next dose"), 4: last day it held, 5: days, 6: last dose, 7: gap, 8: slack */
			$text  = sprintf( __( '%1$s · %2$s: %3$s was due by %4$s (%5$d days after %6$s). The next dose counts as a new first dose; another follows %7$d to %8$d days after it.', 'fishotel-misc-plugin' ), $where, $named, $which, \FisHotel\Misc\Dates::us( Replay::add_days( (string) $walk['last'], (int) $rule['slack'] ) ), (int) $rule['slack'], \FisHotel\Misc\Dates::us( (string) $walk['last'] ), (int) $rule['gap'], (int) $rule['slack'] );
			$by    = Replay::add_days( (string) $walk['last'], (int) $rule['slack'] );
			/* translators: %s: date */
			$shown = array( $by, sprintf( __( 'due by %s', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $by ) ) );
		} elseif ( self::last_assumed( $walk ) ) {
			/* translators: 1: water, 2: medication, 3: doses after the first, 4: "every other day" */
			$text  = sprintf( __( '%1$s · %2$s: no dose is logged for this run — the run is broken. The next dose starts a new run: it and %3$d more, %4$s.', 'fishotel-misc-plugin' ), $where, $named, $needed - 1, self::every_words( (int) $rule['gap'], (int) $rule['slack'] ) );
			$shown = array( '', '' );
		} else {
			/* translators: 1: water, 2: medication, 3: last dose, 4: doses after the first, 5: "every other day" */
			$text  = sprintf( __( '%1$s · %2$s: no dose since %3$s — the run is broken. The next dose starts a new run: it and %4$d more, %5$s.', 'fishotel-misc-plugin' ), $where, $named, \FisHotel\Misc\Dates::us( (string) $walk['last'] ), $needed - 1, self::every_words( (int) $rule['gap'], (int) $rule['slack'] ) );
			/* translators: %s: date */
			$shown = array( (string) $walk['last'], sprintf( __( 'no dose since %s', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( (string) $walk['last'] ) ) );
		}
		if ( $none_here ) {
			// The water it stands in now runs no such medication: no next dose is asked here, so none is promised.
			foreach ( array( ' Today is the last day this run holds; the doses after it move one day later.', ' Today is the last day this run holds.' ) as $tail ) {
				$text = str_replace( $tail, '', $text );
			}
			$cut = strpos( $text, ' The next dose' );
			if ( false !== $cut ) {
				$text = substr( $text, 0, $cut );
			}
			if ( '' !== (string) $ended ) {
				/* translators: %s: date */
				$text .= ' ' . sprintf( __( 'These fish finished their quarantine on %s: nothing more of this run is asked.', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( (string) $ended ) );
			} elseif ( $over ) {
				/* translators: %s: water (the building the line names) */
				$text .= ' ' . sprintf( __( '%s asks nothing more of this run.', 'fishotel-misc-plugin' ), $where );
			} else {
				/* translators: 1: water, 2: medication */
				$text .= ' ' . sprintf( __( 'The schedule of %1$s has no %2$s run now: nothing more of this run is asked there.', 'fishotel-misc-plugin' ), $where, $label );
			}
		}
		if ( $mixed ) {
			// One line for groups at different doses: each group with its own, the group entered first first (never the
			// order of the tanks: a move between two tanks of one building changes only the tank named, J6).
			usort(
				$doses,
				static function ( $a, $b ) {
					return self::entered_order( $a[0]['id'] ?? 0 ) <=> self::entered_order( $b[0]['id'] ?? 0 );
				}
			);
			$parts = array();
			foreach ( $doses as $one ) {
				/* translators: 1: group, 2: dose number, 3: doses in a run */
				$parts[] = sprintf( __( '%1$s: dose %2$d of %3$d', 'fishotel-misc-plugin' ), self::groups_text( array( $one[0] ) ), (int) $one[1], $needed );
			}
			$text = rtrim( $text ) . ' (' . implode( '; ', $parts ) . ').';
		}
		if ( $baths ) {
			// The new bath and move day, as soon as it moves (the day it is if the next dose goes in today).
			$text .= ' ' . ( 1 === count( $baths )
				/* translators: %s: date */
				? sprintf( __( 'The bath moves to %s.', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( (string) $baths[0] ) )
				/* translators: %s: dates */
				: sprintf( __( 'The baths move to %s.', 'fishotel-misc-plugin' ), implode( ', ', array_map( array( '\FisHotel\Misc\Dates', 'us' ), $baths ) ) ) );
		}
		return array(
			'id'      => $water['key'] . '|' . $subject . '|' . $due,
			'water'   => (string) $water['key'],
			'where'   => $where,
			'kind'    => 'run',
			'subject' => $subject,
			'due'     => (string) $due,
			'step'    => $label,
			'for'     => '',
			'groups'  => array(),
			'state'   => (string) $walk['state'],
			'med'     => (string) $med,
			'n'       => (int) $walk['n'],
			'missed'  => 'broken' === (string) $walk['state'] ? $in_run + 1 : (int) $walk['n'],
			'needed'  => $needed,
			'red'     => ! empty( $rule['late_red'] ) || 'broken' === $walk['state'] || '' === (string) $walk['last'],
			'shown'   => $shown,
			'text'    => $text,
		);
	}

	/**
	 * The groups of a held line by fish order (pure): "6 groups of fish
	 * order 2026-14 (Tank 511, 512)"; a group with no fish order by its fish.
	 *
	 * @param array[] $stays Groups (batch_order_ref, tank_number, species, qty_live).
	 * @return string
	 */
	public static function groups_text( array $stays ) {
		$by    = array();
		$loose = array();
		foreach ( $stays as $stay ) {
			$ref = (string) ( $stay['batch_order_ref'] ?? '' );
			if ( ! empty( $stay['early'] ) ) {
				$loose[] = Early_Qt::short_text( $stay ); // Never a number of groups or fish: nothing is counted (0.46.42).
				continue;
			}
			if ( '' === $ref ) {
				$loose[] = Qt_Start::group_name( $stay );
				continue;
			}
			$by[ $ref ][] = $stay;
		}
		$parts = array();
		foreach ( $by as $ref => $list ) {
			$nums = array();
			foreach ( $list as $stay ) {
				if ( ! empty( $stay['tank_number'] ) ) {
					$nums[ (int) $stay['tank_number'] ] = true;
				}
			}
			ksort( $nums );
			/* translators: 1: groups, 2: fish order ref */
			$part = sprintf( _n( '%1$d group of fish order %2$s', '%1$d groups of fish order %2$s', count( $list ), 'fishotel-misc-plugin' ), count( $list ), $ref );
			if ( $nums ) {
				/* translators: %s: tank numbers */
				$part .= ' (' . sprintf( __( 'Tank %s', 'fishotel-misc-plugin' ), implode( ', ', array_keys( $nums ) ) ) . ')';
			}
			$parts[] = $part;
		}
		return implode( '; ', array_merge( $parts, $loose ) );
	}

	/**
	 * The copper-start item of a water: the groups held since one QT start.
	 *
	 * @param array   $water  Water.
	 * @param string  $start  Their QT start.
	 * @param array[] $stays  The groups.
	 * @param int[]   $ids    Their stay ids.
	 * @param array   $copper copper_start().
	 * @param string  $today  Site date.
	 * @param string  $qt     Their QT start, when the day judged is a later one (the first day in quarantine water).
	 * @param array   $judge  The water it is judged in (null = this one).
	 * @param string  $member The first of its groups (the line's id).
	 * @return array
	 */
	private static function held_item( array $water, $start, array $stays, array $ids, array $copper, $today, $qt = '', $judge = null, $member = '' ) {
		$label = (string) $water['label'];
		$judge = is_array( $judge ) ? $judge : $water;
		$where = $label;
		// The day judged, and the water it stood in that day when that is another one ("12-01-26 in Building 600").
		$on = (string) $judge['key'] !== (string) $water['key']
			/* translators: 1: date, 2: water */
			? sprintf( __( '%1$s in %2$s', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $start ), (string) $judge['label'] )
			: \FisHotel\Misc\Dates::us( $start );
		$days  = (int) $copper['days'];
		if ( Replay::is_date( $qt ) && $qt !== (string) $start ) {
			$groups = self::groups_text( $stays );
			$text   = $days > 1
				/* translators: 1: water, 2: groups, 3: date, 4: days, 5: date */
				? sprintf( __( '%1$s · QT has not started for %2$s: no copper since %3$s, the first day they were in quarantine water (%4$d days; QT start %5$s). Nothing else is due for them until it starts.', 'fishotel-misc-plugin' ), $where, $groups, $on, $days, \FisHotel\Misc\Dates::us( $qt ) )
				/* translators: 1: water, 2: groups, 3: date, 4: date */
				: sprintf( __( '%1$s · QT has not started for %2$s: no copper was logged on %3$s, the first day they were in quarantine water (QT start %4$s). Nothing else is due for them until it starts.', 'fishotel-misc-plugin' ), $where, $groups, $on, \FisHotel\Misc\Dates::us( $qt ) );
		} else {
			$groups = self::groups_text( $stays );
			$text   = $days > 1
				/* translators: 1: water, 2: groups, 3: date, 4: days */
				? sprintf( __( '%1$s · QT has not started for %2$s: no copper since %3$s, their QT start day (%4$d days). Nothing else is due for them until it starts.', 'fishotel-misc-plugin' ), $where, $groups, $on, $days )
				/* translators: 1: water, 2: groups, 3: date */
				: sprintf( __( '%1$s · QT has not started for %2$s: no copper was logged on %3$s, their QT start day. Nothing else is due for them until it starts.', 'fishotel-misc-plugin' ), $where, $groups, $on );
		}
		return array(
			'id'      => $water['key'] . '|' . self::COPPER_START . '|' . $start . ( '' !== (string) $member ? '|' . $member : '' ),
			'water'   => (string) $water['key'],
			'where'   => $label,
			'kind'    => 'copper_start',
			'subject' => self::COPPER_START,
			'due'     => (string) $start,
			'step'    => '',
			'for'     => '',
			'groups'  => array_values( array_unique( array_map( 'intval', $ids ) ) ),
			'copper'  => $copper,
			'text'    => $text,
		);
	}

	/* ============================================================== */
	/*  The answers (desk and phone)                                   */
	/* ============================================================== */

	/**
	 * A short fingerprint of a line as a page showed it: an answer posted
	 * from a page drawn before the line changed is refused (stale page).
	 *
	 * @param array $item An item of room().
	 * @return string
	 */
	public static function sig( array $item ) {
		return substr( sha1( (string) ( $item['id'] ?? '' ) . '|' . (string) ( $item['sig_text'] ?? ( $item['text'] ?? '' ) ) ), 0, 12 );
	}

	/**
	 * The medication a line doses ('' when it doses none, or several).
	 *
	 * @param array $item Item.
	 * @return string
	 */
	public static function item_medication( array $item ) {
		$kind = (string) ( $item['kind'] ?? '' );
		if ( 'run' === $kind ) {
			return (string) ( $item['med'] ?? '' );
		}
		if ( 'copper_step' === $kind || 'copper_start' === $kind ) {
			return 'copper';
		}
		if ( 'step' === $kind && 'dose' === (string) ( $item['step_kind'] ?? '' ) && ! Todo::combo( (string) $item['step'] ) ) {
			return (string) Protocol::medication_key( (string) $item['step'] );
		}
		return '';
	}

	/**
	 * What a line is called in an answer: "Water change 25 %", "Metronidazole dose 3", "copper on the QT start day".
	 *
	 * @param array $item Item.
	 * @return string
	 */
	public static function item_name( array $item ) {
		$kind = (string) ( $item['kind'] ?? '' );
		if ( 'run' === $kind ) {
			/* translators: 1: medication, 2: dose number */
			return sprintf( __( '%1$s dose %2$d', 'fishotel-misc-plugin' ), (string) $item['step'], (int) ( $item['missed'] ?? ( $item['n'] ?? 1 ) ) );
		}
		if ( 'copper_start' === $kind ) {
			return __( 'copper on the QT start day', 'fishotel-misc-plugin' );
		}
		if ( 'copper_test' === $kind ) {
			return __( 'Copper test', 'fishotel-misc-plugin' );
		}
		return (string) ( $item['step'] ?? '' );
	}

	/**
	 * The answers offered for a line (pure), in the order the page shows
	 * them: verb, label, and what it asks for — a day (min, max, the day
	 * it defaults to), an amount (medication, unit), a reading, a reason.
	 *
	 * @param array  $item     An item of room().
	 * @param string $today    Site date.
	 * @param array  $settings Settings (medications).
	 * @return array[]
	 */
	public static function offers( array $item, $today, array $settings = array() ) {
		$kind  = (string) ( $item['kind'] ?? '' );
		$due   = (string) ( $item['due'] ?? '' );
		$med   = self::item_medication( $item );
		$unit  = '';
		if ( '' !== $med ) {
			// The unit a dose of it is logged in ("Metronidazole 5.1 g"), else the medication's own.
			$row  = Medications::get( $med, Medications::from_settings( $settings ) );
			$unit = isset( Protocol::MEDICATIONS[ $med ]['unit'] ) ? (string) Protocol::MEDICATIONS[ $med ]['unit'] : ( is_array( $row ) && '' !== (string) ( $row['unit'] ?? '' ) ? (string) $row['unit'] : 'g' );
		}
		$amount = '' !== $med ? array(
			'med'  => $med,
			'unit' => $unit,
		) : null;
		$out = array();
		$add = static function ( $verb, $label, array $needs = array() ) use ( &$out ) {
			$out[] = array_merge(
				array(
					'verb'   => $verb,
					'label'  => $label,
					'date'   => null,
					'amount' => null,
					'value'  => false,
					'reason' => false,
				),
				$needs
			);
		};
		$us = \FisHotel\Misc\Dates::us( $due );
		if ( 'copper_start' === $kind ) {
			$copper = (array) ( $item['copper'] ?? array() );
			$add( 'qt_today', __( 'Copper went in today — QT starts today', 'fishotel-misc-plugin' ) );
			if ( strcmp( Replay::add_days( $due, 1 ), Replay::add_days( (string) $today, -1 ) ) <= 0 ) {
				$add(
					'qt_on',
					__( 'Copper went in on this day — QT starts that day', 'fishotel-misc-plugin' ),
					array(
						'date'   => array(
							'min'   => Replay::add_days( $due, 1 ),
							'max'   => Replay::add_days( (string) $today, -1 ),
							'value' => Replay::add_days( (string) $today, -1 ),
						),
						'amount' => is_array( $amount ) ? $amount + array( 'optional' => true ) : null,
					)
				);
			}
			/* translators: %s: date */
			$add( 'logcu', sprintf( __( 'It went in on %s — log it now', 'fishotel-misc-plugin' ), $us ), array( 'amount' => $amount ) );
			$last = isset( $copper['last_reading'] ) && is_array( $copper['last_reading'] ) ? $copper['last_reading'] : null;
			if ( null !== $last && strcmp( (string) $last['date'], Replay::add_days( $due, -3 ) ) >= 0 && (float) $last['value'] + 0.0001 >= (float) ( $copper['level'] ?? 0 ) ) {
				/* translators: 1: reading, 2: date */
				$add( 'hadcu', sprintf( __( 'The water already had copper (%1$s on %2$s)', 'fishotel-misc-plugin' ), Dose::level_text( (float) $last['value'] ), \FisHotel\Misc\Dates::us( (string) $last['date'] ) ) );
			}
			$add(
				'qt_later',
				__( 'QT starts later, on this day', 'fishotel-misc-plugin' ),
				array(
					'date' => array(
						'min'   => Replay::add_days( (string) $today, 1 ),
						'max'   => Replay::add_days( (string) $today, Replay::QT_START_MAX_AHEAD ),
						'value' => Replay::add_days( (string) $today, 1 ),
					),
				)
			);
			return $out;
		}
		/* translators: %s: date */
		$done_label = sprintf( __( 'It was done on %s — log it now', 'fishotel-misc-plugin' ), $us );
		if ( array_key_exists( 'log_ok', $item ) && empty( $item['log_ok'] ) ) {
			// Due on a day the group stood in other water: nothing is written here for that day.
			$add( 'skip', __( 'Not done', 'fishotel-misc-plugin' ), array( 'reason' => true ) );
			return $out;
		}
		if ( 'copper_test' === $kind ) {
			$add( 'done', $done_label, array( 'value' => true ) );
		} elseif ( null !== $amount ) {
			$add( 'done', $done_label, array( 'amount' => $amount ) );
		} else {
			$add( 'done', $done_label );
		}
		if ( 'run' !== $kind && strcmp( Replay::add_days( $due, 1 ), (string) $today ) <= 0 ) {
			$add(
				'late',
				__( 'Done late, on this day', 'fishotel-misc-plugin' ),
				array(
					'date' => array(
						'min'   => Replay::add_days( $due, 1 ),
						'max'   => (string) $today,
						'value' => (string) $today,
					),
				)
			);
		}
		$add( 'skip', __( 'Not done', 'fishotel-misc-plugin' ), array( 'reason' => true ) );
		return $out;
	}

	/**
	 * The answer to a missed line, or "No extra dose", or "Take back" — the
	 * one writer the desk and the phone share. Everything is worked out
	 * again here, fresh, before anything is written: a line that is no
	 * longer open, or that changed since the page was drawn (sig), is
	 * refused and nothing is written. A thing done and not logged is
	 * written as the row it should have been, on its day (noon, shop time;
	 * a dose " · logged late …"); an answer is one note row on the water
	 * with the hidden marker; a QT start moves through Qt_Start::set().
	 *
	 * @param object     $store     Store (or the tests' fake).
	 * @param array      $raw       verb, id, sig, date, amount, unit, value, reason, row.
	 * @param array      $base      actor_id, source.
	 * @param string     $today     Site date.
	 * @param array      $settings  Settings.
	 * @param array|null $protocols Settings::protocols() (null = read).
	 * @return array{message?: string, error?: string, log_ids?: int[]}
	 */
	public static function answer( $store, array $raw, array $base, $today, array $settings, $protocols = null ) {
		// Who may answer is the caller's: the desk's request() (Clean_Room::CAPABILITY and the nonce), the phone's guard.
		$text  = static function ( $key ) use ( $raw ) {
			return isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ? trim( sanitize_text_field( (string) $raw[ $key ] ) ) : '';
		};
		$verb  = sanitize_key( $text( 'verb' ) );
		$gone  = array( 'error' => __( 'That is no longer open — the list was redrawn.', 'fishotel-misc-plugin' ) );
		$read  = self::read( $store, (string) $today, $settings, $protocols );
		$room  = $read['room'];
		$base  = array(
			'actor_id' => (int) ( $base['actor_id'] ?? 0 ),
			'source'   => (string) ( $base['source'] ?? 'manual' ),
		);

		if ( 'off' === $verb ) {
			$row = (int) $text( 'row' );
			foreach ( (array) $room['answered'] as $answer ) {
				if ( (int) $answer['id'] === $row && $row > 0 ) {
					// Taken back where the answer was written.
					$place = null;
					foreach ( $read['logs'] as $log ) {
						if ( (int) ( $log['id'] ?? 0 ) === $row ) {
							$place = $log;
						}
					}
					$note = __( 'Taken back:', 'fishotel-misc-plugin' ) . ' ' . (string) $answer['text'] . self::marker_off( $row );
					$id   = null !== $place
						? self::write_at( $store, $place, array( 'kind' => 'note', 'value' => null, 'note' => $note ), $base )
						: self::write_note( $store, $read['tanks'], (string) $answer['water'], $note, $base );
					// A copper-start answer that logged the copper: that entry stays in the log (a row of the water), and
					// it is what ends the hold — so the hold does not come back (FUZZ-5 TB: say so, never "open again").
					$stays = '';
					if ( self::COPPER_START === (string) $answer['subject'] ) {
						foreach ( $read['logs'] as $log ) {
							$kind = (string) ( $log['kind'] ?? '' );
							if ( ( 'copper' === $kind || ( 'dose' === $kind && 'copper' === Protocol::medication_key( (string) ( $log['note'] ?? '' ) ) ) ) && self::site_day( (string) ( $log['logged_at'] ?? '' ), Clean_Room::timezone() ) === (string) $answer['due'] && self::site_day( (string) ( $log['created_at'] ?? '' ), Clean_Room::timezone() ) === (string) $answer['day'] ) {
								$stays = (string) $answer['due'];
							}
						}
					}
					return false === $id ? array( 'error' => __( 'It could not be saved.', 'fishotel-misc-plugin' ) ) : array(
						'message' => '' !== $stays
							/* translators: %s: date */
							? sprintf( __( 'Taken back. The copper it logged for %s stays in the log, so these fish are not held again.', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $stays ) )
							: __( 'Taken back. It is open again.', 'fishotel-misc-plugin' ),
						'log_ids' => array( (int) $id ),
					);
				}
			}
			return $gone;
		}

		$id = $text( 'id' );
		if ( 'noextra' === $verb ) {
			foreach ( (array) $room['extras'] as $extra ) {
				if ( (string) $extra['id'] === $id ) {
					$name = Protocol::medication_label( (string) $extra['med'] );
					/* translators: 1: medication, 2: date */
					$note = sprintf( __( 'No extra dose (%1$s, offered for %2$s)', 'fishotel-misc-plugin' ), $name, \FisHotel\Misc\Dates::us( (string) $extra['date'] ) ) . self::marker( 'noextra', (string) $extra['water'], 'course:' . $extra['med'], (string) $extra['date'] );
					$log  = self::write_note( $store, $read['tanks'], (string) $extra['water'], $note, $base );
					/* translators: %s: medication */
					return false === $log ? array( 'error' => __( 'It could not be saved.', 'fishotel-misc-plugin' ) ) : array( 'message' => sprintf( __( 'No extra %s dose.', 'fishotel-misc-plugin' ), $name ), 'log_ids' => array( (int) $log ) );
				}
			}
			return $gone;
		}

		// The line by its id (unique on the screen); its groups are found again here, fresh.
		$item = null;
		foreach ( (array) $room['items'] as $candidate ) {
			if ( (string) $candidate['id'] === $id ) {
				$item = $candidate;
			}
		}
		if ( null === $item || self::sig( $item ) !== $text( 'sig' ) ) {
			return $gone; // No longer open, or the page showed it otherwise (a stale page).
		}
		$offer = null;
		foreach ( self::offers( $item, (string) $today, $settings ) as $candidate ) {
			if ( $candidate['verb'] === $verb ) {
				$offer = $candidate;
			}
		}
		if ( null === $offer ) {
			return array( 'error' => __( 'That answer is not offered for this line.', 'fishotel-misc-plugin' ) );
		}

		$due   = (string) $item['due'];
		$water = (string) $item['water']; // Where the line is listed: a water its groups stand in now (the answer note).
		$at    = (string) ( $item['at'] ?? $water ); // The water of the day it is about.
		$name  = self::item_name( $item );
		$date  = '';
		if ( null !== $offer['date'] ) {
			$date = Replay::is_date( $text( 'date' ) ) ? $text( 'date' ) : '';
			if ( '' === $date || strcmp( $date, $offer['date']['min'] ) < 0 || strcmp( $date, $offer['date']['max'] ) > 0 ) {
				return array( 'error' => self::pick_words( (string) $offer['date']['min'], (string) $offer['date']['max'] ) );
			}
		}
		$amount = null;
		if ( null !== $offer['amount'] && ( empty( $offer['amount']['optional'] ) || '' !== $text( 'amount' ) ) ) {
			$amount = is_numeric( $text( 'amount' ) ) ? (float) $text( 'amount' ) : 0.0;
			if ( $amount <= 0 || $amount >= 100000 ) {
				return array( 'error' => __( 'How much went in? Type the amount.', 'fishotel-misc-plugin' ) );
			}
		}
		$unit = in_array( $text( 'unit' ), Medications::UNITS, true ) ? $text( 'unit' ) : (string) ( $offer['amount']['unit'] ?? 'g' );
		// The groups a run line answers for, each on its own due day.
		$extra = 'run' === (string) $item['kind'] ? self::members_extra( (array) ( $item['members'] ?? array() ), $due ) : '';

		switch ( $verb ) {
			case 'done':
				return self::answer_done( $store, $read, $item, $offer, $amount, $unit, $text( 'value' ), $base, (string) $today );
			case 'late':
				if ( 'step' === $item['kind'] && '' !== self::item_medication( $item ) && ! self::dosed_on( $read, $at, self::item_medication( $item ), $date ) ) {
					/* translators: %s: medication */
					return array( 'error' => sprintf( __( 'Log the %s dose first, then answer.', 'fishotel-misc-plugin' ), Protocol::medication_label( self::item_medication( $item ) ) ) );
				}
				/* translators: 1: date, 2: step, 3: date */
				$note = sprintf( __( 'Done late on %1$s (%2$s, due %3$s)', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $date ), $name, \FisHotel\Misc\Dates::us( $due ) ) . self::marker( 'late', $at, (string) $item['subject'], $due, $date );
				$log  = self::write_note( $store, $read['tanks'], $water, $note, $base );
				/* translators: 1: step, 2: date, 3: date */
				return false === $log ? array( 'error' => __( 'It could not be saved.', 'fishotel-misc-plugin' ) ) : array( 'message' => sprintf( __( 'Answered: %1$s of %2$s — done late, %3$s.', 'fishotel-misc-plugin' ), $name, \FisHotel\Misc\Dates::us( $due ), \FisHotel\Misc\Dates::us( $date ) ), 'log_ids' => array( (int) $log ) );
			case 'skip':
				$reason = $text( 'reason' );
				if ( strlen( $reason ) < 3 || strlen( $reason ) > 200 ) {
					return array( 'error' => __( 'Why was it not done? A few words.', 'fishotel-misc-plugin' ) );
				}
				/* translators: 1: reason, 2: step, 3: date */
				$note = sprintf( __( 'Not done: %1$s (%2$s, due %3$s)', 'fishotel-misc-plugin' ), $reason, $name, \FisHotel\Misc\Dates::us( $due ) ) . self::marker( 'skip', 'run' === (string) $item['kind'] ? $water : $at, (string) $item['subject'], $due, $extra );
				$log  = self::write_note( $store, $read['tanks'], $water, $note, $base );
				/* translators: 1: step, 2: date, 3: reason */
				return false === $log ? array( 'error' => __( 'It could not be saved.', 'fishotel-misc-plugin' ) ) : array( 'message' => sprintf( __( 'Answered: %1$s of %2$s — not done: %3$s.', 'fishotel-misc-plugin' ), $name, \FisHotel\Misc\Dates::us( $due ), $reason ), 'log_ids' => array( (int) $log ) );
			case 'hadcu':
			case 'logcu':
			case 'qt_today':
			case 'qt_on':
			case 'qt_later':
				$day = 'qt_today' === $verb ? (string) $today : ( in_array( $verb, array( 'hadcu', 'logcu' ), true ) ? $due : $date );
				return self::answer_start( $store, $read, $item, $verb, $day, $amount, $unit, $base, (string) $today, $settings, $protocols );
		}
		return array( 'error' => __( 'That answer is not offered for this line.', 'fishotel-misc-plugin' ) );
	}

	/**
	 * The words of a day out of range (pure): "Pick a day between 12-06-26
	 * and 12-07-26." — "Pick 12-06-26." when the range is one day.
	 *
	 * @param string $min First day.
	 * @param string $max Last day.
	 * @return string
	 */
	public static function pick_words( $min, $max ) {
		if ( (string) $min === (string) $max ) {
			/* translators: %s: date */
			return sprintf( __( 'Pick %s.', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( (string) $min ) );
		}
		/* translators: 1: date, 2: date */
		return sprintf( __( 'Pick a day between %1$s and %2$s.', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( (string) $min ), \FisHotel\Misc\Dates::us( (string) $max ) );
	}

	/**
	 * "It was done on <day> — log it now": the row that should have been
	 * written that day — a dose (amount), a reading (value) or a tick — in
	 * the water the line is about on that day (item 'at': the water of the
	 * due day; a run line offers it only when all its groups stood in one
	 * water that day).
	 *
	 * @param object     $store  Store.
	 * @param array      $read   read().
	 * @param array      $item   Item.
	 * @param array      $offer  offers() entry.
	 * @param float|null $amount Amount.
	 * @param string     $unit   Unit.
	 * @param string     $value  Posted reading.
	 * @param array      $base   actor_id, source.
	 * @param string     $today  Site date.
	 * @return array
	 */
	private static function answer_done( $store, array $read, array $item, array $offer, $amount, $unit, $value, array $base, $today ) {
		$due   = (string) $item['due'];
		$water = (string) ( $item['at'] ?? $item['water'] );
		$name  = self::item_name( $item );
		$late  = sprintf( /* translators: %s: date */ __( 'logged late %s', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $today ) );
		if ( null === self::water_place( $read['tanks'], $water ) ) {
			/* translators: %s: date */
			return array( 'error' => sprintf( __( 'The water of %s is no longer set up: nothing can be logged in it.', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $due ) ) );
		}
		if ( self::row_there( $read, $water, null !== $offer['amount'] ? (string) $offer['amount']['med'] : ( ! empty( $offer['value'] ) ? 'reading' : '' ), $due ) ) {
			/* translators: %s: date */
			return array( 'error' => sprintf( __( 'It is already logged for %s.', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $due ) ) );
		}
		if ( ! empty( $offer['value'] ) ) {
			if ( ! is_numeric( $value ) || (float) $value < 0 || (float) $value > 10 ) {
				return array( 'error' => __( 'Type the reading (0 to 10).', 'fishotel-misc-plugin' ) );
			}
			$log  = self::write_row( $store, $read['tanks'], $water, array( 'kind' => 'copper', 'value' => round( (float) $value, 2 ), 'note' => $late, 'logged_at' => Store::site_noon_utc( $due ) ), $base );
			$what = 'copper ' . Dose::level_text( (float) $value );
		} elseif ( null !== $offer['amount'] ) {
			$med  = (string) $offer['amount']['med'];
			$log  = self::late_dose( $store, $read['tanks'], $water, $med, (float) $amount, $unit, $due, $base, $today );
			$what = Protocol::dose_text( $med, (float) $amount, $unit );
		} else {
			$kind = in_array( (string) ( $item['step_kind'] ?? '' ), Todo::TICK_KINDS, true ) ? (string) $item['step_kind'] : 'other';
			$log  = self::write_row( $store, $read['tanks'], $water, array( 'kind' => $kind, 'value' => null, 'note' => (string) $item['subject'], 'logged_at' => Store::site_noon_utc( $due ) ), $base );
			$at   = self::water_place( $read['tanks'], $water );
			Shelf_Book::ticked( $store, (int) $log, $kind, (string) $item['subject'], $at['building'], $at['tank'] ); // A tick like any other (0.46.40).
			$what = $name;
		}
		if ( false === $log ) {
			return array( 'error' => __( 'It could not be saved.', 'fishotel-misc-plugin' ) );
		}
		$where = $water !== (string) $item['water'] ? (string) ( $item['at_where'] ?? '' ) : '';
		return array(
			'message' => '' !== $where
				/* translators: 1: date, 2: water, 3: what, 4: date */
				? sprintf( __( 'Logged for %1$s in %2$s: %3$s (entered %4$s).', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $due ), $where, $what, \FisHotel\Misc\Dates::us( $today ) )
				/* translators: 1: date, 2: what, 3: date */
				: sprintf( __( 'Logged for %1$s: %2$s (entered %3$s).', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $due ), $what, \FisHotel\Misc\Dates::us( $today ) ),
			'log_ids' => array( (int) $log ),
		);
	}

	/**
	 * The copper-start answers. Each reads and writes in the water the
	 * group stood in on the day it is about (its timeline), and is refused
	 * before anything is written when that was no quarantine water. Every
	 * answer but "QT starts later" ends the hold by itself: a 'started' /
	 * 'hadcu' note is the record for each group and its QT start, so it is
	 * never held again for that day — the next morning, after any move,
	 * with or without a copper row. A QT start spent in the Clean Room
	 * moves to the day judged (or the later day chosen). Every group is
	 * checked BEFORE anything is written (Replay::qt_start_check(),
	 * Qt_Start's own words).
	 *
	 * @param object     $store     Store.
	 * @param array      $read      read().
	 * @param array      $item      The copper-start item.
	 * @param string     $verb      hadcu|logcu|qt_today|qt_on|qt_later.
	 * @param string     $day       The day the QT starts on (hadcu / logcu: the day judged).
	 * @param float|null $amount    Copper that went in that day (qt_on, logcu).
	 * @param string     $unit      Unit.
	 * @param array      $base      actor_id, source.
	 * @param string     $today     Site date.
	 * @param array      $settings  Settings.
	 * @param array|null $protocols Settings::protocols().
	 * @return array
	 */
	private static function answer_start( $store, array $read, array $item, $verb, $day, $amount, $unit, array $base, $today, array $settings, $protocols = null ) {
		$here    = (string) $item['water'];
		$level   = (float) ( $item['copper']['level'] ?? 0 );
		$members = array_map( 'strval', (array) ( $item['members'] ?? array() ) );
		// The water of that day: where its groups stood.
		if ( in_array( $verb, array( 'hadcu', 'logcu' ), true ) ) {
			$water = (string) $item['at'];
		} else {
			$water = self::water_on( (array) ( $item['timeline'] ?? array() ), $day );
			if ( 'qt_today' === $verb || '' === $water ) {
				$water = 'qt_today' === $verb ? $here : $water;
			}
		}
		if ( 'qt_later' !== $verb && ( '' === $water || ! self::quarantine_water( $read['tanks'], $water ) ) ) {
			/* translators: %s: date */
			return array( 'error' => sprintf( __( 'These fish were in no quarantine water on %s: their QT cannot start that day.', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $day ) ) );
		}
		$rows = array();
		foreach ( $read['logs'] as $row ) {
			if ( self::row_water( $row, self::tanks_by_id( $read['tanks'] ) ) === $water && self::site_day( (string) ( $row['logged_at'] ?? '' ), Clean_Room::timezone() ) === $day ) {
				$rows[] = $row;
			}
		}
		$had  = self::copper_in( $rows, $level );
		$need = false;
		if ( 'qt_on' === $verb ) {
			$need = ! $had;
			if ( $need && null === $amount ) {
				/* translators: %s: date */
				return array( 'error' => sprintf( __( 'No copper is logged on %s. Type how much went in: it is logged on that day.', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $day ) ) );
			}
		}
		if ( 'logcu' === $verb ) {
			if ( self::row_there( $read, $water, 'copper', $day ) ) {
				/* translators: %s: date */
				return array( 'error' => sprintf( __( 'It is already logged for %s.', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $day ) ) );
			}
			$need = true;
		}
		$for     = array_fill_keys( $members, $day );
		$started = 'qt_later' === $verb ? '' : self::marker( 'hadcu' === $verb ? 'hadcu' : 'started', $water, self::COPPER_START, $day, self::members_extra( $for, $day ) );
		// Every group checked first: nothing is written when one of them cannot start that day.
		if ( ! Qt_Start::ready() ) {
			return array( 'error' => Qt_Start::updating_text() );
		}
		$move   = false;
		// The fish orders of the line not checked in yet (0.46.42): the same check; their QT start is on the order's record.
		$orders = array();
		foreach ( (array) ( $read['early'] ?? array() ) as $one ) {
			if ( in_array( (int) $one['id'], array_map( 'intval', (array) $item['groups'] ), true ) ) {
				$orders[] = $one;
				$check    = (string) $one['qt_start_date'] === $day ? '' : Early_Qt_Order::set_day( $store, $one['order_id'], $day, array( $one['water'] ), $base, $today, $settings, null, false )['error'];
				if ( '' !== $check ) {
					return array( 'error' => $check );
				}
			}
		}
		$groups = array_values( array_diff( array_map( 'intval', (array) $item['groups'] ), array_map( 'intval', array_column( $orders, 'id' ) ) ) );
		foreach ( $groups as $stay_id ) {
			$stay = $store->stay( (int) $stay_id, $today, $settings );
			if ( ! $stay ) {
				return array( 'error' => __( 'That is no longer open — the list was redrawn.', 'fishotel-misc-plugin' ) );
			}
			if ( (string) ( $stay['qt_start_date'] ?? '' ) === $day ) {
				continue; // Its QT start is that day already (the answer is the record of it).
			}
			$move = true;
			// However long after Received (the fish were held all along): the answer is always answerable.
			$check = Replay::qt_start_check( $day, $stay['qt_start_override'] ?? null, (string) $stay['checkin_date'], $today, (string) $stay['status'], null );
			if ( 'ok' !== $check && 'same' !== $check ) {
				return array( 'error' => Qt_Start::refusal( $check, (string) $stay['checkin_date'] ) );
			}
		}
		$ids  = array();
		$done = array(
			'error'     => '',
			'set'       => array(),
			'stays'     => array(),
			'event_ids' => array(),
		);
		if ( $move ) {
			$done = Qt_Start::set( $store, $groups, $day, $base, $today, $settings, true );
			if ( '' !== (string) $done['error'] ) {
				return array( 'error' => (string) $done['error'] );
			}
		}
		foreach ( $orders as $one ) {
			if ( (string) $one['qt_start_date'] !== $day ) {
				$set = Early_Qt_Order::set_day( $store, $one['order_id'], $day, array( $one['water'] ), $base, $today, $settings, null );
				if ( '' !== $set['error'] ) {
					return array( 'error' => $set['error'] );
				}
			}
		}
		if ( $need ) {
			$ids[] = self::late_dose( $store, $read['tanks'], $water, 'copper', (float) $amount, $unit, $day, $base, $today );
		}
		if ( '' !== $started ) {
			$ids[] = self::write_note( $store, $read['tanks'], $here, self::start_sentence( $verb, $day, $item ) . $started, $base );
		}
		$stays = array();
		foreach ( $groups as $stay_id ) {
			$stay = $store->stay( (int) $stay_id, $today, $settings );
			if ( $stay ) {
				$stays[] = $stay;
			}
		}
		if ( $orders && ! $stays ) {
			return array(
				'message'   => self::early_message( $verb, $day, $orders, $need, (float) $amount, $unit ) . self::start_after( $store, $item, $verb, $day, $had || $need, $today, $settings, $protocols ),
				'log_ids'   => array_values( array_filter( array_map( 'intval', $ids ) ) ),
				'event_ids' => array(),
			);
		}
		$received = array();
		foreach ( $stays as $stay ) {
			$received[ (string) $stay['checkin_date'] ] = true;
		}
		$n = count( $stays );
		if ( 'qt_today' === $verb ) {
			$message = $move ? Qt_Start::today_message( $done ) : sprintf( /* translators: %d: groups */ _n( 'QT started today for %d group.', 'QT started today for %d groups.', max( 1, $n ), 'fishotel-misc-plugin' ), $n );
		} elseif ( 'hadcu' === $verb ) {
			/* translators: %s: date */
			$message = sprintf( __( 'Noted: the water already had copper. QT start stays %s.', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $day ) );
			if ( $move ) {
				/* translators: %s: date */
				$message = sprintf( __( 'Noted: the water already had copper. QT now starts %s, the first day the fish were in quarantine water.', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $day ) );
			}
		} elseif ( 'logcu' === $verb ) {
			/* translators: 1: date, 2: the dose, 3: date */
			$message = sprintf( __( 'Logged for %1$s: %2$s. QT start stays %3$s.', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $day ), Protocol::dose_text( 'copper', (float) $amount, $unit ), \FisHotel\Misc\Dates::us( $day ) );
			if ( $move ) {
				/* translators: 1: date, 2: the dose, 3: date */
				$message = sprintf( __( 'Logged for %1$s: %2$s. QT now starts %3$s, the first day the fish were in quarantine water.', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $day ), Protocol::dose_text( 'copper', (float) $amount, $unit ), \FisHotel\Misc\Dates::us( $day ) );
			}
		} else {
			/* translators: 1: date, 2: groups */
			$message = sprintf( _n( 'QT now starts %1$s for %2$d group.', 'QT now starts %1$s for %2$d groups.', max( 1, $n ), 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $day ), $n );
			if ( 1 === count( $received ) ) {
				/* translators: %s: date */
				$message .= ' ' . sprintf( __( 'Received stays %s.', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( (string) array_keys( $received )[0] ) );
			}
		}
		if ( in_array( $verb, array( 'qt_today', 'qt_on', 'qt_later' ), true ) ) {
			// How far after Received that is (any distance is taken for this answer: the fish were held).
			$after = 1 === count( $received ) && Replay::is_date( (string) array_keys( $received )[0] ) ? (int) Replay::day_number( (string) array_keys( $received )[0], $day ) - 1 : 0;
			if ( $after > 0 ) {
				/* translators: %d: days */
				$message .= ' ' . sprintf( _n( 'That is %d day after Received.', 'That is %d days after Received.', $after, 'fishotel-misc-plugin' ), $after );
			}
		}
		foreach ( $orders as $one ) {
			/* translators: %s: "fish order 2027-A1 (not checked in yet)" */
			$message .= ' ' . sprintf( __( 'The same for %s.', 'fishotel-misc-plugin' ), Early_Qt::short_text( $one ) );
		}
		return array(
			'message'   => $message . self::start_after( $store, $item, $verb, $day, $had || $need, $today, $settings, $protocols ),
			'log_ids'   => array_values( array_filter( array_map( 'intval', $ids ) ) ),
			'event_ids' => (array) $done['event_ids'],
		);
	}

	/**
	 * What a copper-start answer says when the fish of its line are not
	 * checked in yet (pure; 0.46.42).
	 *
	 * @param string  $verb   hadcu|logcu|qt_today|qt_on|qt_later.
	 * @param string  $day    The QT start now.
	 * @param array[] $orders Stand-ins.
	 * @param bool    $logged Copper was logged on that day by this answer.
	 * @param float   $amount How much.
	 * @param string  $unit   Unit.
	 * @return string
	 */
	private static function early_message( $verb, $day, array $orders, $logged, $amount, $unit ) {
		$who = ucfirst( implode( '; ', array_map( array( Early_Qt::class, 'short_text' ), $orders ) ) );
		$us  = \FisHotel\Misc\Dates::us( (string) $day );
		$out = $logged
			/* translators: 1: date, 2: the dose */
			? sprintf( __( 'Logged for %1$s: %2$s.', 'fishotel-misc-plugin' ), $us, Protocol::dose_text( 'copper', (float) $amount, $unit ) ) . ' ' : '';
		if ( 'hadcu' === $verb || 'logcu' === $verb ) {
			$out .= 'hadcu' === $verb ? __( 'Noted: the water already had copper.', 'fishotel-misc-plugin' ) . ' ' : '';
			/* translators: 1: fish orders, 2: date */
			return $out . sprintf( __( '%1$s: QT start stays %2$s.', 'fishotel-misc-plugin' ), $who, $us );
		}
		/* translators: 1: fish orders, 2: date, 3: date */
		return $out . sprintf( __( '%1$s: QT now starts %2$s. Received stays %3$s.', 'fishotel-misc-plugin' ), $who, $us, \FisHotel\Misc\Dates::us( (string) $orders[0]['checkin_date'] ) );
	}

	/**
	 * The sentence of a copper-start answer note (what History shows).
	 *
	 * @param string $verb hadcu|logcu|qt_today|qt_on.
	 * @param string $day  The QT start it records.
	 * @param array  $item The line.
	 * @return string
	 */
	private static function start_sentence( $verb, $day, array $item ) {
		if ( 'hadcu' === $verb ) {
			$last = (array) ( $item['copper']['last_reading'] ?? array() );
			/* translators: 1: reading, 2: date, 3: date */
			return sprintf( __( 'The water already had copper, %1$s on %2$s (QT start %3$s)', 'fishotel-misc-plugin' ), Dose::level_text( (float) ( $last['value'] ?? 0 ) ), \FisHotel\Misc\Dates::us( (string) ( $last['date'] ?? $day ) ), \FisHotel\Misc\Dates::us( $day ) );
		}
		/* translators: %s: date */
		return sprintf( __( 'QT started %s (answered)', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $day ) );
	}

	/**
	 * What a copper-start answer adds to its words (worked out again after
	 * it was written): "Log today's copper on the To do list." when the QT
	 * starts today with no copper logged; and, when the QT start is an
	 * old day, how long ago and the medication runs that got no dose since.
	 *
	 * @param object     $store     Store.
	 * @param array      $item      The line.
	 * @param string     $verb      The answer.
	 * @param string     $day       The QT start now.
	 * @param bool       $copper    Copper is logged on that day.
	 * @param string     $today     Site date.
	 * @param array      $settings  Settings.
	 * @param array|null $protocols Protocols.
	 * @return string
	 */
	private static function start_after( $store, array $item, $verb, $day, $copper, $today, array $settings, $protocols ) {
		if ( 'qt_later' === $verb ) {
			return '';
		}
		$out = '';
		if ( (string) $day === (string) $today && ! $copper ) {
			$out .= ' ' . __( 'Log today\'s copper on the To do list.', 'fishotel-misc-plugin' );
		}
		$ago = Courses::apart( (string) $day, (string) $today );
		if ( $ago < 1 ) {
			return $out;
		}
		$runs = 0;
		$room = self::read( $store, (string) $today, $settings, $protocols )['room'];
		foreach ( (array) $room['items'] as $other ) {
			if ( 'run' === (string) $other['kind'] && array_intersect( array_map( 'intval', (array) $other['groups'] ), array_map( 'intval', (array) $item['groups'] ) ) ) {
				$runs++;
			}
		}
		if ( $runs < 1 && ( $ago < 2 || ! in_array( $verb, array( 'hadcu', 'logcu' ), true ) ) ) {
			return $out; // Nothing to say: the QT start is yesterday, or the day just chosen, and no run is behind.
		}
		$out .= ' ' . ( 0 === strpos( (string) $item['water'], 's' )
			/* translators: 1: date, 2: days */
			? sprintf( _n( 'The tank\'s first treatment day %1$s is %2$d day ago.', 'The tank\'s first treatment day %1$s is %2$d days ago.', $ago, 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( (string) $day ), $ago )
			/* translators: 1: date, 2: days */
			: sprintf( _n( 'Their QT start %1$s is %2$d day ago.', 'Their QT start %1$s is %2$d days ago.', $ago, 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( (string) $day ), $ago ) );
		if ( $runs > 0 ) {
			/* translators: %d: red lines */
			$out .= ' ' . sprintf( _n( 'The medication doses since then are not logged: %d red line says which.', 'The medication doses since then are not logged: %d red lines say which.', $runs, 'fishotel-misc-plugin' ), $runs );
		}
		return $out;
	}

	/**
	 * Whether a water key is a temporary tank set up for quarantine, or a
	 * Spa building (pure on the tanks read).
	 *
	 * @param array[] $tanks Tanks.
	 * @param string  $water Water key.
	 * @return bool
	 */
	private static function quarantine_water( array $tanks, $water ) {
		foreach ( $tanks as $tank ) {
			if ( self::tank_water( $tank ) !== (string) $water ) {
				continue;
			}
			if ( Layout::is_slot( $tank ) ) {
				return Temp_Tanks::KIND_QUARANTINE === Temp_Tanks::kind( $tank['setup']['kind'] ?? '' );
			}
			return 'spa' === (string) ( $tank['building']['area'] ?? '' );
		}
		return false;
	}

	/**
	 * One row where another was written (the same tank, or building).
	 *
	 * @param object $store Store.
	 * @param array  $place The row (tank_id, building_id).
	 * @param array  $log   kind, value, note.
	 * @param array  $base  actor_id, source.
	 * @return int|false
	 */
	private static function write_at( $store, array $place, array $log, array $base ) {
		$log = array_merge( $log, $base );
		return (int) ( $place['tank_id'] ?? 0 ) > 0 ? $store->log_tank( (int) $place['tank_id'], $log ) : $store->log_building( (int) ( $place['building_id'] ?? 0 ), $log );
	}

	/**
	 * Tanks by id.
	 *
	 * @param array[] $tanks Tanks.
	 * @return array
	 */
	private static function tanks_by_id( array $tanks ) {
		$out = array();
		foreach ( $tanks as $tank ) {
			$out[ (int) $tank['id'] ] = $tank;
		}
		return $out;
	}

	/**
	 * Whether a dose of a medication was logged in a water on a day.
	 *
	 * @param array  $read  read().
	 * @param string $water Water key.
	 * @param string $med   Medication key.
	 * @param string $day   Y-m-d.
	 * @return bool
	 */
	private static function dosed_on( array $read, $water, $med, $day ) {
		$by_id = self::tanks_by_id( $read['tanks'] );
		foreach ( $read['logs'] as $row ) {
			if ( 'dose' === (string) ( $row['kind'] ?? '' ) && (string) $med === (string) Protocol::medication_key( (string) ( $row['note'] ?? '' ) ) && self::row_water( $row, $by_id ) === $water && self::site_day( (string) ( $row['logged_at'] ?? '' ), Clean_Room::timezone() ) === $day ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether the row a late answer would write is already there (pure on
	 * read()): a dose of the medication ('copper': copper_in() at any
	 * level — a dose or a reading at the first step's level), or a copper
	 * reading ('reading'), in the water on the day. '' = never.
	 *
	 * @param array  $read  read().
	 * @param string $water Water key.
	 * @param string $what  Medication key, 'reading' or ''.
	 * @param string $day   Y-m-d.
	 * @return bool
	 */
	private static function row_there( array $read, $water, $what, $day ) {
		if ( '' === (string) $what ) {
			return false;
		}
		$by_id = self::tanks_by_id( $read['tanks'] );
		foreach ( $read['logs'] as $row ) {
			if ( self::row_water( $row, $by_id ) !== (string) $water || self::site_day( (string) ( $row['logged_at'] ?? '' ), Clean_Room::timezone() ) !== (string) $day ) {
				continue;
			}
			$kind = (string) ( $row['kind'] ?? '' );
			if ( 'reading' === $what ? 'copper' === $kind && null !== ( $row['value'] ?? null ) : 'dose' === $kind && (string) $what === (string) Protocol::medication_key( (string) ( $row['note'] ?? '' ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Where a water's rows are written: a building's on the building, a
	 * temporary tank's on its slot. Null when the water is gone.
	 *
	 * @param array[] $tanks Tanks (slots with their setup).
	 * @param string  $water Water key.
	 * @return array{building: int, tank: int}|null
	 */
	private static function water_place( array $tanks, $water ) {
		if ( 0 === strpos( (string) $water, 'b' ) ) {
			return array(
				'building' => (int) substr( (string) $water, 1 ),
				'tank'     => 0,
			);
		}
		foreach ( $tanks as $tank ) {
			if ( Layout::is_slot( $tank ) && ! empty( $tank['setup']['id'] ) && 's' . (int) $tank['setup']['id'] === (string) $water ) {
				return array(
					'building' => (int) ( $tank['building_id'] ?? 0 ),
					'tank'     => (int) $tank['id'],
				);
			}
		}
		return null;
	}

	/**
	 * One row on a water (log_building() / log_tank()).
	 *
	 * @param object  $store Store.
	 * @param array[] $tanks Tanks.
	 * @param string  $water Water key.
	 * @param array   $log   kind, value, note, logged_at.
	 * @param array   $base  actor_id, source.
	 * @return int|false
	 */
	private static function write_row( $store, array $tanks, $water, array $log, array $base ) {
		$place = self::water_place( $tanks, $water );
		if ( null === $place ) {
			return false;
		}
		$log = array_merge( $log, $base );
		return $place['tank'] > 0 ? $store->log_tank( $place['tank'], $log ) : $store->log_building( $place['building'], $log );
	}

	/**
	 * An answer note on a water (now).
	 *
	 * @param object  $store Store.
	 * @param array[] $tanks Tanks.
	 * @param string  $water Water key.
	 * @param string  $note  The sentence and its marker.
	 * @param array   $base  actor_id, source.
	 * @return int|false
	 */
	private static function write_note( $store, array $tanks, $water, $note, array $base ) {
		return self::write_row(
			$store,
			$tanks,
			$water,
			array(
				'kind'  => 'note',
				'value' => null,
				'note'  => (string) $note,
			),
			$base
		);
	}

	/**
	 * A dose that went in on a past day, written as the real dose row of
	 * that day (noon, shop time), its note " · logged late <today>".
	 *
	 * @param object  $store  Store.
	 * @param array[] $tanks  Tanks.
	 * @param string  $water  Water key.
	 * @param string  $med    Medication key.
	 * @param float   $amount Amount.
	 * @param string  $unit   Unit.
	 * @param string  $day    The day it went in.
	 * @param array   $base   actor_id, source.
	 * @param string  $today  Site date.
	 * @return int|false
	 */
	private static function late_dose( $store, array $tanks, $water, $med, $amount, $unit, $day, array $base, $today ) {
		$place = self::water_place( $tanks, $water );
		if ( null === $place ) {
			return false;
		}
		/* translators: %s: date */
		$note = sprintf( __( 'logged late %s', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $today ) );
		return $store->log_dose( $place['building'], $place['tank'], $med, (float) $amount, (string) $unit, $note, (int) $base['actor_id'], (string) $base['source'], Store::site_noon_utc( $day ) );
	}

	/* ============================================================== */
	/*  The same words on the phone, the Board and Today (0.46.39)     */
	/* ============================================================== */

	/**
	 * What a missed line is called in a short list (pure): the medication
	 * of a run, "copper reading" for a missed reading, "QT not started" for
	 * a copper start, else the step's own label. One name for one thing on
	 * the phone's strip, the Board and the Today line.
	 *
	 * @param array $item An item of room().
	 * @return string
	 */
	public static function short_name( array $item ) {
		$kind = (string) ( $item['kind'] ?? '' );
		if ( 'run' === $kind ) {
			return (string) ( $item['step'] ?? '' );
		}
		if ( 'copper_test' === $kind ) {
			return __( 'copper reading', 'fishotel-misc-plugin' );
		}
		if ( 'copper_start' === $kind ) {
			return __( 'QT not started', 'fishotel-misc-plugin' );
		}
		return (string) ( $item['step'] ?? '' );
	}

	/**
	 * Missed lines as short parts (pure): one per name (and water, when
	 * $with_where), in the order of the list, with its days —
	 * "Metronidazole (12-06-26)", "copper reading in Building 500
	 * (12-05-26, 12-06-26)".
	 *
	 * @param array[] $items      Items of room().
	 * @param bool    $with_where Name the water too.
	 * @return string[]
	 */
	public static function short_parts( array $items, $with_where = false ) {
		$by = array();
		foreach ( $items as $item ) {
			$name = self::short_name( (array) $item );
			$key  = ( $with_where ? (string) ( $item['water'] ?? '' ) : '' ) . '|' . $name;
			if ( ! isset( $by[ $key ] ) ) {
				$by[ $key ] = array(
					/* translators: 1: what was missed, 2: water */
					'name' => $with_where ? sprintf( __( '%1$s in %2$s', 'fishotel-misc-plugin' ), $name, (string) ( $item['where'] ?? '' ) ) : $name,
					'days' => array(),
				);
			}
			// The day the desk line names (a run: "no dose since …", "due by …", or none), else the day it was due.
			$shown = isset( $item['shown'] ) && is_array( $item['shown'] ) ? $item['shown'] : array( (string) ( $item['due'] ?? '' ), \FisHotel\Misc\Dates::us( (string) ( $item['due'] ?? '' ) ) );
			if ( '' !== (string) $shown[0] ) {
				$by[ $key ]['days'][ (string) $shown[0] ] = (string) $shown[1];
			}
		}
		$out = array();
		foreach ( $by as $part ) {
			ksort( $part['days'] );
			$out[] = $part['days'] ? $part['name'] . ' (' . implode( ', ', $part['days'] ) . ')' : $part['name'];
		}
		return $out;
	}

	/**
	 * The open items of one water (pure).
	 *
	 * @param array  $missed room() (or the list's 'missed').
	 * @param string $water  'b12' / 's40'.
	 * @return array[]
	 */
	public static function items_of( array $missed, $water ) {
		$out = array();
		foreach ( (array) ( $missed['items'] ?? array() ) as $item ) {
			if ( (string) ( $item['water'] ?? '' ) === (string) $water && '' !== (string) $water ) {
				$out[] = $item;
			}
		}
		return $out;
	}

	/**
	 * The water key of a room tank (a slot: its setup; '' for a free slot).
	 *
	 * @param array $tank Room tank (building_id, setup, number, building).
	 * @return string
	 */
	public static function tank_water( array $tank ) {
		if ( Layout::is_slot( $tank ) ) {
			return ! empty( $tank['setup']['id'] ) ? 's' . (int) $tank['setup']['id'] : '';
		}
		return (int) ( $tank['building_id'] ?? 0 ) > 0 ? 'b' . (int) $tank['building_id'] : '';
	}

	/**
	 * The red strip under a tank's title on the phone (pure): "Missed in
	 * this water: Metronidazole (12-06-26) — answer on To do"; '' when
	 * nothing in its water is open.
	 *
	 * @param array  $missed room().
	 * @param string $water  The tank's water.
	 * @return string
	 */
	public static function strip_text( array $missed, $water ) {
		$items = self::items_of( $missed, $water );
		if ( ! $items ) {
			return '';
		}
		/* translators: %s: what was missed, with its days */
		return sprintf( __( 'Missed in this water: %s — answer on To do', 'fishotel-misc-plugin' ), implode( ' · ', self::short_parts( $items ) ) );
	}

	/**
	 * The red line under a building's (or a temporary tank's) header on
	 * the Board (pure): "Missed: Metronidazole (12-06-26) · copper reading
	 * (12-05-26) — answer on To do"; '' when nothing is open there.
	 *
	 * @param array  $missed room().
	 * @param string $water  'b12' / 's40'.
	 * @return string
	 */
	public static function board_text( array $missed, $water ) {
		$items = self::items_of( $missed, $water );
		if ( ! $items ) {
			return '';
		}
		/* translators: %s: what was missed, with its days */
		return sprintf( __( 'Missed: %s — answer on To do', 'fishotel-misc-plugin' ), implode( ' · ', self::short_parts( $items ) ) );
	}

	/**
	 * "· 3 missed" for a count (pure); '' for none.
	 *
	 * @param int $count Open items.
	 * @return string
	 */
	public static function count_text( $count ) {
		$count = (int) $count;
		/* translators: %d: missed steps */
		return $count > 0 ? sprintf( _n( '%d missed', '%d missed', $count, 'fishotel-misc-plugin' ), $count ) : '';
	}

	/**
	 * The Tools Today line's key.
	 *
	 * @var string
	 */
	const TODAY_KEY = 'clean-room-missed';

	/**
	 * The most characters of the Today line (as Past_Due's lines).
	 *
	 * @var int
	 */
	const LINE_MAX = 160;

	/**
	 * The Tools Today line (pure): "Missed in the fish room: 3 —
	 * Metronidazole in Building 500 (12-06-26), copper reading in Building
	 * 500 (12-05-26)." — at most LINE_MAX characters, the rest "… and 2
	 * more"; linked to the red box on To do. Null when nothing is open.
	 *
	 * @param array  $missed room().
	 * @param string $url    The To do tab.
	 * @return array|null
	 */
	public static function today_line( array $missed, $url ) {
		$count = (int) ( $missed['count'] ?? 0 );
		if ( $count <= 0 ) {
			return null;
		}
		$parts = self::short_parts( (array) ( $missed['items'] ?? array() ), true );
		/* translators: %d: missed steps */
		$lead = sprintf( __( 'Missed in the fish room: %d — ', 'fishotel-misc-plugin' ), $count );
		$text = '';
		$n    = count( $parts );
		for ( $shown = $n; $shown >= 1; $shown-- ) {
			$more = $n - $shown;
			/* translators: %d: how many more */
			$tail = $more > 0 ? ' ' . sprintf( __( '… and %d more', 'fishotel-misc-plugin' ), $more ) . '.' : '.';
			$text = $lead . implode( ', ', array_slice( $parts, 0, $shown ) ) . $tail;
			if ( strlen( $text ) <= self::LINE_MAX ) {
				break;
			}
		}
		if ( strlen( $text ) > self::LINE_MAX ) {
			$text = function_exists( 'mb_strcut' ) ? mb_strcut( $text, 0, self::LINE_MAX - 3, 'UTF-8' ) . '…' : substr( $text, 0, self::LINE_MAX );
		}
		return array(
			'key'    => self::TODAY_KEY,
			'group'  => 'fish-room',
			'text'   => $text,
			'detail' => __( 'Each one needs an answer on To do.', 'fishotel-misc-plugin' ),
			'url'    => '' !== (string) $url ? (string) $url . '#fh-missed' : '',
			'count'  => $count,
			'tone'   => 'bad',
		);
	}

	/**
	 * The Today section's lines with the missed line (pure): one already
	 * there under its key is replaced, never doubled; none when null.
	 *
	 * @param mixed      $lines What the filter carries so far.
	 * @param array|null $line  today_line().
	 * @return array[]
	 */
	public static function with_today_line( $lines, $line ) {
		$out = array();
		foreach ( is_array( $lines ) ? $lines : array() as $existing ) {
			if ( is_array( $existing ) && self::TODAY_KEY === (string) ( $existing['key'] ?? '' ) ) {
				continue;
			}
			$out[] = $existing;
		}
		if ( is_array( $line ) ) {
			$out[] = $line;
		}
		return $out;
	}

	/**
	 * The phone's red box (pure; Front_Desk::todo_screen()): the same
	 * lines, answers and words as the desk's, ready to draw — each line its
	 * id, fingerprint (sig), text and answers (offers()); the answers of
	 * the last days with Take back; the units an amount may be in. Empty
	 * when nothing is open and nothing was answered lately.
	 *
	 * @param array  $missed   room().
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return array
	 */
	public static function screen( array $missed, $today, array $settings = array() ) {
		$count    = (int) ( $missed['count'] ?? 0 );
		$answered = (array) ( $missed['answered'] ?? array() );
		if ( $count <= 0 && ! $answered ) {
			return array();
		}
		$items = array();
		foreach ( (array) ( $missed['items'] ?? array() ) as $item ) {
			$items[] = array(
				'id'     => (string) $item['id'],
				'sig'    => self::sig( $item ),
				'water'  => (string) $item['water'],
				'kind'   => (string) $item['kind'],
				'text'   => (string) $item['text'],
				'offers' => self::offers( $item, (string) $today, $settings ),
			);
		}
		$lately = array();
		foreach ( $answered as $answer ) {
			$lately[] = array(
				'id'   => (int) $answer['id'],
				'text' => (string) $answer['text'],
				'day'  => \FisHotel\Misc\Dates::us( (string) ( $answer['day'] ?? '' ) ),
			);
		}
		return array(
			'count'     => $count,
			/* translators: %d: missed steps */
			'title'     => sprintf( __( 'Missed — each one needs an answer (%d)', 'fishotel-misc-plugin' ), $count ),
			'lead'      => __( 'Nothing here moves by itself. History keeps every answer.', 'fishotel-misc-plugin' ),
			'countText' => self::count_text( $count ),
			'items'     => $items,
			'answered'  => $lately,
			'units'     => array_values( Medications::UNITS ),
		);
	}
}
