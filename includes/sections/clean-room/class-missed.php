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
	 * The option: { since, reset, plan, rules, finish_follows } (autoload,
	 * well under 1 kB). since = the first day judged, written ONCE at the
	 * first boot of 0.46.39 (add_option()); reset = "Count missed steps
	 * from today"; plan = water or template => the day its schedule was
	 * last changed ('b12', 's40', 't:<template>', 'default'); rules = the
	 * run rules (Courses::rule()); finish_follows = the bath and the move
	 * wait for late runs.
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
	 * The runs read this many days of doses (Store::logs_since()).
	 *
	 * @var int
	 */
	const READ_BACK = 60;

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
	 * extra dose (noextra), the water already had copper (hadcu), and an
	 * answer taken back (off).
	 *
	 * @var string[]
	 */
	const VERBS = array( 'skip', 'late', 'noextra', 'hadcu', 'off' );

	/**
	 * The subject of the copper-start item in a marker.
	 *
	 * @var string
	 */
	const COPPER_START = 'copper start';

	/* ============================================================== */
	/*  The option and the fences                                      */
	/* ============================================================== */

	/**
	 * The option in its shape, from whatever is stored (pure).
	 *
	 * @param mixed $raw Stored value.
	 * @return array{since: string, reset: string, plan: array<string, string>, rules: array, finish_follows: bool}
	 */
	public static function normalize_option( $raw ) {
		$raw  = is_array( $raw ) ? $raw : array();
		$plan = array();
		foreach ( (array) ( $raw['plan'] ?? array() ) as $key => $date ) {
			if ( is_scalar( $date ) && Replay::is_date( (string) $date ) && '' !== (string) $key ) {
				$plan[ (string) $key ] = (string) $date;
			}
		}
		$rules = array();
		foreach ( (array) ( $raw['rules'] ?? array() ) as $key => $rule ) {
			if ( 'off' === $rule ) {
				$rules[ (string) $key ] = 'off';
			} elseif ( is_array( $rule ) ) {
				$rules[ (string) $key ] = $rule;
			}
		}
		return array(
			'since'          => isset( $raw['since'] ) && Replay::is_date( $raw['since'] ) ? (string) $raw['since'] : '',
			'reset'          => isset( $raw['reset'] ) && Replay::is_date( $raw['reset'] ) ? (string) $raw['reset'] : '',
			'plan'           => $plan,
			'rules'          => $rules,
			'finish_follows' => ! array_key_exists( 'finish_follows', $raw ) || ! empty( $raw['finish_follows'] ),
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
	 * The plan fences a change of schedule writes (pure): today for each
	 * key, a key already later than today is kept.
	 *
	 * @param array    $option normalize_option().
	 * @param string[] $keys   'b12', 's40', 't:<template>', 'default'.
	 * @param string   $today  Site date.
	 * @return array The option with the fences.
	 */
	public static function with_plan( array $option, array $keys, $today ) {
		$option = self::normalize_option( $option );
		foreach ( $keys as $key ) {
			$key = (string) $key;
			if ( '' === $key || ! Replay::is_date( $today ) ) {
				continue;
			}
			if ( ! isset( $option['plan'][ $key ] ) || strcmp( $option['plan'][ $key ], (string) $today ) < 0 ) {
				$option['plan'][ $key ] = (string) $today;
			}
		}
		return $option;
	}

	/**
	 * Store the plan fences of a change of schedule (see with_plan()).
	 *
	 * @param string[] $keys  Keys.
	 * @param string   $today Site date.
	 * @return void
	 */
	public static function mark_plan( array $keys, $today ) {
		if ( ! $keys || ! function_exists( 'update_option' ) ) {
			return;
		}
		update_option( self::OPTION, self::with_plan( self::ensure_since( $today ), $keys, $today ), true );
	}

	/**
	 * The plan keys one Settings → Protocol operation fences (pure): the
	 * template saved, reset, renamed (both names) or deleted; a new default
	 * fences every building that runs the default; a deleted template the
	 * buildings that named it.
	 *
	 * @param string  $op        save|add|rename|delete|make_default|reset.
	 * @param array   $result    Settings::apply_protocol_op() (template, renamed).
	 * @param array[] $buildings The buildings BEFORE the change (id, schedule).
	 * @return string[]
	 */
	public static function protocol_fences( $op, array $result, array $buildings ) {
		$keys = array();
		switch ( (string) $op ) {
			case 'save':
			case 'reset':
				$keys[] = 't:' . (string) ( $result['template'] ?? '' );
				break;
			case 'rename':
			case 'delete':
				$old = (string) ( $result['renamed'][0] ?? '' );
				$new = (string) ( $result['renamed'][1] ?? '' );
				$keys[] = 't:' . $old;
				if ( '' !== $new ) {
					$keys[] = 't:' . $new;
				}
				foreach ( $buildings as $building ) {
					if ( '' !== $old && $old === (string) ( $building['schedule'] ?? '' ) ) {
						$keys[] = 'b' . (int) $building['id'];
					}
				}
				if ( 'delete' === (string) $op ) {
					$keys[] = 'default';
				}
				break;
			case 'make_default':
				$keys[] = 'default';
				break;
			default:
				break;
		}
		return array_values( array_unique( array_filter( $keys, static function ( $key ) {
			return 't:' !== $key && '' !== $key;
		} ) ) );
	}

	/**
	 * The first day judged in one water (pure): the latest of the day
	 * 0.46.39 first ran, "Count missed steps from today", and the days its
	 * schedule (or the template it runs, or the default when it runs the
	 * default) was last changed. '' = no fence at all.
	 *
	 * @param array  $option       normalize_option().
	 * @param string $water        'b12' / 's40'.
	 * @param string $template     The template it runs ('' for a slot).
	 * @param bool   $runs_default Whether it runs the default (no schedule of its own).
	 * @return string
	 */
	public static function fence( array $option, $water, $template = '', $runs_default = false ) {
		$days = array( (string) ( $option['since'] ?? '' ), (string) ( $option['reset'] ?? '' ) );
		$plan = (array) ( $option['plan'] ?? array() );
		$days[] = (string) ( $plan[ (string) $water ] ?? '' );
		if ( '' !== (string) $template ) {
			$days[] = (string) ( $plan[ 't:' . $template ] ?? '' );
		}
		if ( $runs_default ) {
			$days[] = (string) ( $plan['default'] ?? '' );
		}
		$out = '';
		foreach ( $days as $day ) {
			if ( Replay::is_date( $day ) && strcmp( $day, $out ) > 0 ) {
				$out = $day;
			}
		}
		return $out;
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
	 * @param string $extra   A day (late) or stay ids "345,346" (hadcu); '' = none.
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

	/* ============================================================== */
	/*  Copper starts the QT                                           */
	/* ============================================================== */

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
	 * @param string  $area  Area ('' for a temporary tank: its own place).
	 * @param array[] $rows  The water's rows of that day.
	 * @param string  $date  That day.
	 * @param bool    $slot  A temporary tank (its own ticks only).
	 * @return array<string, array> key => { label, kind, step, done }
	 */
	public static function day_items( array $steps, $day, $area, array $rows, $date, $slot ) {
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
		foreach ( Todo::settle_combos( Protocol::todo( $steps, $clock, $date, $slot ? '' : (string) $area, $rows ), $rows ) as $item ) {
			if ( 'feed' === (string) $item['kind'] ) {
				continue;
			}
			$key  = Protocol::tick_key( (string) $item['label'] );
			$done = ! empty( $item['done'] ) || ( ! $slot && Todo::ticked( $key, $rows ) );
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
	 * The day the system last learned a group's Received day or QT start
	 * (pure): the typing day (created_at) of its arrival and of its latest
	 * "checkin:" / "qt_start:" note (or the undo of one). A day before it
	 * is not judged for that group: nobody could have seen it due.
	 *
	 * @param array[]                   $events The group's events.
	 * @param \DateTimeZone|string|null $tz     Zone.
	 * @return string
	 */
	public static function known_on( array $events, $tz = null ) {
		$tz    = null === $tz ? Clean_Room::timezone() : $tz;
		$clock = array();
		foreach ( $events as $event ) {
			$note = (string) ( $event['note'] ?? '' );
			if ( 'arrival' === (string) ( $event['type'] ?? '' ) && (int) ( $event['qty'] ?? 0 ) > 0 ) {
				$clock[ (int) ( $event['id'] ?? 0 ) ] = true;
			} elseif ( 'note' === (string) ( $event['type'] ?? '' ) && ( 0 === strpos( $note, Replay::NOTE_CHECKIN ) || 0 === strpos( $note, Replay::NOTE_QT_START ) ) ) {
				$clock[ (int) ( $event['id'] ?? 0 ) ] = true;
			}
		}
		$days = array();
		foreach ( $events as $event ) {
			$id   = (int) ( $event['id'] ?? 0 );
			$note = (string) ( $event['note'] ?? '' );
			$undo = 0 === strpos( $note, Replay::NOTE_UNDO ) && ctype_digit( substr( $note, strlen( Replay::NOTE_UNDO ) ) ) ? (int) substr( $note, strlen( Replay::NOTE_UNDO ) ) : 0;
			if ( isset( $clock[ $id ] ) || ( $undo > 0 && isset( $clock[ $undo ] ) ) ) {
				$days[] = self::site_day( (string) ( $event['created_at'] ?? '' ), $tz );
			}
		}
		return self::latest( $days );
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
		$lately = array();
		$from   = Replay::add_days( (string) $today, 1 - self::ANSWERED_DAYS );
		foreach ( $found as $answer ) {
			if ( isset( $back[ $answer['id'] ] ) ) {
				continue;
			}
			unset( $answer['water_row'] );
			$live[ $answer['water'] . '|' . $answer['subject'] . '|' . $answer['due'] ] = $answer;
			$day = (string) $answer['day'];
			if ( '' !== $day && strcmp( $day, $from ) >= 0 ) {
				$lately[] = $answer;
			}
		}
		return array(
			'live'   => $live,
			'lately' => array_reverse( $lately ),
		);
	}

	/**
	 * The water of a log row: its building's water, or its slot's setup.
	 *
	 * @param array $row   Log row (tank_id, building_id, setup_id).
	 * @param array $by_id Tanks by id.
	 * @return string
	 */
	private static function row_water( array $row, array $by_id ) {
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
	 * Missed steps, runs and finish shifts of the whole room (pure; the
	 * one function every screen reads, through for_request()).
	 *
	 * @param array $in {
	 *   buildings: array[] (Store::buildings()), tanks: array[] (room tanks: occupants, setup),
	 *   protocols: array (Settings::protocols()), settings: array (copper_floor), option: array
	 *   (normalize_option()), logs: array[] (Store::logs_since()), events: array[]
	 *   (Store::clock_events()), today: string, tz: zone (optional)
	 * }
	 * @return array{waters: array, items: array[], steps: array, shift: array, course_lines: array, count: int, answered: array[]}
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
			'course_lines' => array(),
			'count'        => 0,
			'answered'     => array(),
		);
		if ( ! Replay::is_date( $today ) ) {
			return $out;
		}
		$look_back = Replay::add_days( $today, -self::LOOK_BACK );

		$buildings = array();
		foreach ( (array) ( $in['buildings'] ?? array() ) as $building ) {
			$buildings[ (int) $building['id'] ] = $building;
		}
		$by_id = array();
		foreach ( (array) ( $in['tanks'] ?? array() ) as $tank ) {
			$by_id[ (int) $tank['id'] ] = $tank;
		}

		// The waters, and the groups in each today.
		$waters = array();
		foreach ( Layout::sort_buildings( array_values( $buildings ) ) as $building ) {
			if ( Layout::is_own_water( $building ) ) {
				continue;
			}
			$steps                          = Protocol::steps_for( $building, $protocols );
			$waters[ 'b' . (int) $building['id'] ] = array(
				'key'          => 'b' . (int) $building['id'],
				'type'         => 'system',
				'label'        => Layout::building_label( $building ),
				'quarantine'   => 'spa' === (string) ( $building['area'] ?? '' ),
				'area'         => (string) ( $building['area'] ?? '' ),
				'steps'        => $steps,
				'template'     => Protocol::template_for( $building, $protocols ),
				'runs_default' => '' === Protocol::template_name( $building['schedule'] ?? '' ) || ! isset( $protocols['templates'][ Protocol::template_name( $building['schedule'] ?? '' ) ] ),
				'start'        => '',
				'setup'        => null,
				'groups'       => array(),
			);
		}
		$slots = array();
		foreach ( $by_id as $tank ) {
			if ( Layout::is_slot( $tank ) && ! empty( $tank['setup'] ) && is_array( $tank['setup'] ) ) {
				$slots[ (int) $tank['number'] ] = $tank;
			}
		}
		ksort( $slots );
		foreach ( $slots as $tank ) {
			$setup = (array) $tank['setup'];
			$name  = trim( (string) ( $setup['name'] ?? '' ) );
			$key   = 's' . (int) $setup['id'];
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
		foreach ( $by_id as $tank ) {
			$key = Layout::is_slot( $tank ) ? ( ! empty( $tank['setup']['id'] ) ? 's' . (int) $tank['setup']['id'] : '' ) : 'b' . (int) ( $tank['building_id'] ?? 0 );
			if ( ! isset( $waters[ $key ] ) ) {
				continue;
			}
			foreach ( (array) ( $tank['occupants'] ?? array() ) as $stay ) {
				if ( (int) ( $stay['qty_live'] ?? 0 ) <= 0 || 'in_qt' !== (string) ( $stay['status'] ?? 'in_qt' ) ) {
					continue;
				}
				$stay['tank_number']           = (int) ( $tank['number'] ?? 0 );
				$waters[ $key ]['groups'][]    = $stay;
			}
		}

		// The rows: by water and day; the answers; the doses by medication.
		$pools     = array();
		$med_doses = array();
		foreach ( (array) ( $in['logs'] ?? array() ) as $row ) {
			$water = self::row_water( $row, $by_id );
			$day   = self::site_day( (string) ( $row['logged_at'] ?? '' ), $tz );
			if ( '' === $water || '' === $day ) {
				continue;
			}
			$pools[ $water ][ $day ][] = $row;
			if ( 'dose' === (string) ( $row['kind'] ?? '' ) ) {
				$med = Protocol::medication_key( (string) ( $row['note'] ?? '' ) );
				if ( null !== $med ) {
					$med_doses[ $med ][] = array( $day, $water );
				}
			}
		}
		$answers         = self::answers( (array) ( $in['logs'] ?? array() ), $today, $tz );
		$out['answered'] = $answers['lately'];
		$events_by_stay  = array();
		foreach ( (array) ( $in['events'] ?? array() ) as $event ) {
			$events_by_stay[ (int) ( $event['stay_id'] ?? 0 ) ][] = $event;
		}

		foreach ( $waters as $key => $water ) {
			if ( ! $water['quarantine'] || ! $water['groups'] ) {
				continue;
			}
			$result = self::water( $water, $pools, $med_doses, $events_by_stay, $by_id, $answers['live'], $option, $today, $look_back, $floor, $tz );
			foreach ( $result['steps'] as $stay_id => $steps ) {
				$out['steps'][ $stay_id ] = $steps;
			}
			foreach ( $result['shift'] as $stay_id => $days ) {
				$out['shift'][ $stay_id ] = $days;
			}
			unset( $result['steps'], $result['shift'] );
			$out['waters'][ $key ] = $result;
			foreach ( $result['missed'] as $item ) {
				$out['items'][] = $item;
			}
		}
		$out['count'] = count( $out['items'] );
		return $out;
	}

	/**
	 * One quarantine water's part of room() (pure).
	 *
	 * @param array  $water          The water (key, type, label, area, steps, template, runs_default, start, setup, groups).
	 * @param array  $pools          Every water's rows by day (water => day => rows).
	 * @param array  $med_doses      medication => [ [ day, water ], … ] (every water).
	 * @param array  $events_by_stay Stay id => events.
	 * @param array  $by_id          Tanks by id.
	 * @param array  $live           answers()['live'].
	 * @param array  $option         normalize_option().
	 * @param string $today          Site date.
	 * @param string $look_back      today − LOOK_BACK.
	 * @param float  $floor          Copper floor.
	 * @param mixed  $tz             Zone.
	 * @return array
	 */
	private static function water( array $water, array $pools, array $med_doses, array $events_by_stay, array $by_id, array $live, array $option, $today, $look_back, $floor, $tz ) {
		$key      = (string) $water['key'];
		$pool     = $pools[ $key ] ?? array();
		$slot     = 'temp' === $water['type'];
		$area     = (string) $water['area'];
		$steps    = (array) $water['steps'];
		$fence    = self::fence( $option, $key, (string) $water['template'], ! empty( $water['runs_default'] ) );
		$move_day = Line_Dates::move_day( $steps );
		$cu_step  = self::copper_start_step( $steps, $area );
		$level    = null !== $cu_step ? (float) Dose::step_level( (string) $cu_step['label'] ) : 0.0;
		ksort( $pool );

		// The run medications whose plan fits here.
		$runs = array();
		$keys = array_merge( Courses::seeded_keys(), array_keys( (array) $option['rules'] ) );
		foreach ( array_values( array_unique( $keys ) ) as $med ) {
			$rule = Courses::rule( (string) $med, $option );
			$plan = null !== $rule ? Courses::plan( $steps, (string) $med, $area, $rule ) : null;
			if ( null !== $plan && $plan['fits'] ) {
				$runs[ (string) $med ] = array(
					'rule' => $rule,
					'plan' => $plan,
				);
			}
		}

		// The clocks: each group on its own QT start; a temporary tank on its setup's start.
		$clocks = array();
		if ( $slot ) {
			$setup  = (array) $water['setup'];
			$known  = self::latest( array( self::site_day( (string) ( $setup['updated_at'] ?? '' ), $tz ), self::site_day( (string) ( $setup['created_at'] ?? '' ), $tz ) ) );
			$ids    = array_map( 'intval', array_column( $water['groups'], 'id' ) );
			$clocks[] = array(
				'id'       => 0,
				'stays'    => $ids,
				'groups'   => $water['groups'],
				'start'    => (string) $water['start'],
				'known'    => $known,
				'timeline' => array( array( (string) $water['start'], $key ) ),
			);
		} else {
			foreach ( $water['groups'] as $stay ) {
				if ( ! empty( $stay['qt_waiting'] ) ) {
					continue; // Its QT start is still to come: nothing of it is judged.
				}
				$start  = Replay::is_date( $stay['qt_start_date'] ?? null ) ? (string) $stay['qt_start_date'] : (string) ( $stay['checkin_date'] ?? '' );
				$events = array();
				foreach ( $events_by_stay[ (int) $stay['id'] ] ?? array() as $event ) {
					// What happened by today (a day read again later never sees what came after it).
					if ( strcmp( Replay::event_day( $event, $tz ), $today ) <= 0 ) {
						$events[] = $event;
					}
				}
				$line = self::timeline( $stay, $events, array_values( $by_id ), $tz );
				if ( ! $line ) {
					$line = array( array( $start, $key ) ); // No record says where it went in: here, since its QT start.
				} elseif ( $key !== self::water_on( $line, $today ) ) {
					$line[] = array( $today, $key ); // The room has it here and no record says since when: from today.
				}
				$clocks[] = array(
					'id'       => (int) $stay['id'],
					'stays'    => array( (int) $stay['id'] ),
					'groups'   => array( $stay ),
					'start'    => $start,
					'known'    => self::known_on( $events, $tz ),
					'timeline' => $line,
				);
			}
		}

		$held     = array();
		$judged   = array();
		$out_runs = array();
		foreach ( $clocks as $clock ) {
			if ( ! Replay::is_date( $clock['start'] ) || strcmp( $clock['start'], $today ) > 0 ) {
				continue;
			}
			if ( null !== $cu_step ) {
				// Copper in the water it stood in on its QT start day (a group moved since keeps that day's water).
				$was = self::water_on( $clock['timeline'], $clock['start'] );
				$cs  = self::copper_start( array( 'start' => $clock['start'] ), '' !== $was && isset( $pools[ $was ] ) ? $pools[ $was ] : $pool, $level, $today, self::latest( array( $fence, $look_back ) ) );
				if ( 'held' === $cs['state'] ) {
					$clock['copper'] = $cs;
					$held[]          = $clock;
					continue;
				}
			}
			$judged[] = $clock;
		}

		// The runs: each clock's own walk; one that has no dose yet joins the water's rhythm.
		$walks = array();
		foreach ( $runs as $med => $run ) {
			foreach ( $judged as $at => $clock ) {
				$doses = array();
				foreach ( $med_doses[ $med ] ?? array() as $dose ) {
					if ( in_array( $dose[1], self::waters_on( $clock['timeline'], $dose[0] ), true ) ) {
						$doses[] = $dose[0];
					}
				}
				$judged[ $at ]['doses'][ $med ] = $doses;
				$walks[ $med ][ $at ]           = Courses::run( $run['rule'], $run['plan'], $clock['start'], $doses, $today, self::latest( array( $fence, $clock['known'] ) ) );
			}
		}
		$shift = array();
		foreach ( $runs as $med => $run ) {
			foreach ( $judged as $at => $clock ) {
				$walk = $walks[ $med ][ $at ];
				if ( array() === $walk['counted'] ) {
					$join  = '';
					$first = Replay::add_days( $clock['start'], (int) $run['plan']['days'][0] - 1 );
					foreach ( $walks[ $med ] as $other => $theirs ) {
						if ( $other === $at || ! in_array( $theirs['state'], array( 'upcoming', 'due', 'last_day' ), true ) || array() === $theirs['counted'] ) {
							continue;
						}
						$next = strcmp( $theirs['next_due'], $clock['start'] ) < 0 ? $clock['start'] : $theirs['next_due'];
						if ( Courses::apart( $first, $next ) <= (int) $run['rule']['slack'] - (int) $run['rule']['gap'] && ( '' === $join || strcmp( $next, $join ) < 0 ) ) {
							$join = $next;
						}
					}
					if ( '' !== $join ) {
						$walks[ $med ][ $at ] = Courses::run( $run['rule'], $run['plan'], $clock['start'], $clock['doses'][ $med ], $today, self::latest( array( $fence, $clock['known'] ) ), $join );
					}
				}
				if ( ! empty( $option['finish_follows'] ) ) {
					$shift[ $at ] = max( $shift[ $at ] ?? 0, (int) $walks[ $med ][ $at ]['shift'] );
				}
			}
		}
		// Extras are listed before the (moved) finish only.
		foreach ( $runs as $med => $run ) {
			foreach ( $judged as $at => $clock ) {
				if ( $move_day > 0 ) {
					$finish               = Replay::add_days( $clock['start'], $move_day - 1 + ( $shift[ $at ] ?? 0 ) );
					$walks[ $med ][ $at ] = Courses::run( $run['rule'], $run['plan'], $clock['start'], $clock['doses'][ $med ], $today, self::latest( array( $fence, $clock['known'] ) ), self::join_of( $walks[ $med ][ $at ] ), $finish );
				}
				foreach ( $clock['stays'] as $stay_id ) {
					$out_runs[ $med ]['per_group'][ $stay_id ] = $walks[ $med ][ $at ];
				}
				$out_runs[ $med ]['rule'] = $run['rule'];
				$out_runs[ $med ]['plan'] = $run['plan'];
			}
		}

		$steps_out = array();
		$shift_out = array();
		$candidate = array();
		$days_on   = array();
		foreach ( $judged as $at => $clock ) {
			$eff = self::effective_steps( $steps, array_keys( $runs ), $shift[ $at ] ?? 0, $move_day );
			foreach ( $clock['stays'] as $stay_id ) {
				$steps_out[ $stay_id ] = $eff;
				$shift_out[ $stay_id ] = (int) ( $shift[ $at ] ?? 0 );
			}
			$judge = array();
			foreach ( $eff as $step ) {
				if ( 'feed' === (string) ( $step['kind'] ?? '' ) || self::is_move_step( $step ) || ( null !== $cu_step && $step === $cu_step ) ) {
					continue;
				}
				$judge[] = $step;
			}
			$entered = '';
			foreach ( $clock['timeline'] as $entry ) {
				if ( $key === (string) $entry[1] ) {
					$entered = (string) $entry[0];
				}
			}
			$from = self::latest( array( $fence, $clock['known'], $clock['start'], $look_back, $entered ) );
			for ( $date = $from; '' !== $date && strcmp( $date, $today ) < 0; $date = Replay::add_days( $date, 1 ) ) {
				if ( ! $slot && ! in_array( $key, self::waters_on( $clock['timeline'], $date ), true ) ) {
					continue;
				}
				$dn                    = (int) Replay::day_number( $clock['start'], $date );
				$days_on[ $date ][ $dn ] = true;
				foreach ( self::day_items( $judge, $dn, $area, $pool[ $date ] ?? array(), $date, $slot ) as $item_key => $item ) {
					if ( $item['done'] ) {
						continue;
					}
					$id = $item_key . '|' . $date;
					if ( ! isset( $candidate[ $id ] ) ) {
						$candidate[ $id ] = array(
							'key'    => $item_key,
							'date'   => $date,
							'item'   => $item,
							'days'   => array(),
							'groups' => array(),
						);
					}
					$candidate[ $id ]['days'][ $dn ] = true;
					foreach ( $clock['stays'] as $stay_id ) {
						$candidate[ $id ]['groups'][] = $stay_id;
					}
				}
			}
		}

		$items_run    = array();
		$items_held   = array();
		$items_step   = array();
		foreach ( $out_runs as $med => $info ) {
			$merged = array();
			foreach ( $judged as $at => $clock ) {
				$walk = $walks[ $med ][ $at ];
				// A late dose is red where the rule says so; a missed FIRST dose always is (the second dose's
				// grace, such as the fluke treatment's day 7, is about the gap after a dose, not the first).
				$late = 'last_day' === $walk['state'] && ( ! empty( $info['rule']['late_red'] ) || '' === (string) $walk['last'] );
				if ( ! $late && 'broken' !== $walk['state'] ) {
					continue;
				}
				$due = (string) $walk['next_due'];
				// Judged while the last day its dose held is not before the first day judged (an earlier
				// window was assumed given by the walk itself).
				if ( strcmp( (string) $walk['last_ok'], self::latest( array( $fence, $clock['known'], $look_back ) ) ) < 0 ) {
					continue;
				}
				$subject = 'course:' . $med;
				if ( isset( $live[ $key . '|' . $subject . '|' . $due ] ) && in_array( $live[ $key . '|' . $subject . '|' . $due ]['verb'], array( 'skip', 'late' ), true ) ) {
					continue;
				}
				$id = $med . '|' . $walk['state'] . '|' . $due;
				if ( ! isset( $merged[ $id ] ) ) {
					$merged[ $id ] = self::run_item( $water, $med, $info['rule'], $walk, $due );
				}
				foreach ( $clock['stays'] as $stay_id ) {
					$merged[ $id ]['groups'][] = $stay_id;
				}
			}
			foreach ( $merged as $item ) {
				$items_run[] = $item;
			}
		}

		$by_start = array();
		foreach ( $held as $clock ) {
			$by_start[ $clock['start'] ][] = $clock;
		}
		ksort( $by_start );
		foreach ( $by_start as $start => $clocks ) {
			if ( isset( $live[ $key . '|' . self::COPPER_START . '|' . $start ] ) && 'hadcu' === $live[ $key . '|' . self::COPPER_START . '|' . $start ]['verb'] ) {
				continue;
			}
			$stays = array();
			$ids   = array();
			foreach ( $clocks as $clock ) {
				foreach ( $clock['groups'] as $stay ) {
					$stays[] = $stay;
				}
				foreach ( $clock['stays'] as $stay_id ) {
					$ids[] = $stay_id;
				}
			}
			$items_held[] = self::held_item( $water, (string) $start, $stays, $ids, $clocks[0]['copper'], $today );
		}

		ksort( $candidate );
		uasort(
			$candidate,
			static function ( $a, $b ) {
				$c = strcmp( $a['date'], $b['date'] );
				return 0 !== $c ? $c : strcmp( $a['key'], $b['key'] );
			}
		);
		foreach ( $candidate as $c ) {
			$date    = $c['date'];
			$item    = $c['item'];
			$subject = $c['key'];
			if ( isset( $live[ $key . '|' . $subject . '|' . $date ] ) && in_array( $live[ $key . '|' . $subject . '|' . $date ]['verb'], array( 'skip', 'late' ), true ) ) {
				continue;
			}
			$kind = 'step';
			if ( Protocol::is_copper_test( $item['step'] ) ) {
				$kind = 'copper_test';
			} elseif ( 'dose' === $item['kind'] && 'copper' === Protocol::medication_key( $item['label'] ) && ! Todo::combo( $item['label'] ) ) {
				$kind = 'copper_step';
				if ( self::back_at_level( $pool, $date, $today, $floor ) ) {
					continue; // A reading at the floor or above since: back at level, nothing to answer.
				}
			}
			$days = array_keys( $c['days'] );
			$all  = array_keys( $days_on[ $date ] ?? array() );
			sort( $days );
			sort( $all );
			$for = count( $all ) > 1 && $days !== $all ? Todo::days_text( $days, ' group' ) : '';
			$items_step[] = self::step_item( $water, $kind, $subject, $item['label'], $date, $for, array_values( array_unique( $c['groups'] ) ) );
		}

		$held_ids = array();
		foreach ( $held as $clock ) {
			foreach ( $clock['stays'] as $stay_id ) {
				$held_ids[] = (int) $stay_id;
			}
		}

		return array(
			'key'      => $key,
			'label'    => (string) $water['label'],
			'type'     => (string) $water['type'],
			'fence'    => $fence,
			'held'     => $held_ids,
			'courses'  => $out_runs,
			'missed'   => array_merge( $items_run, $items_held, $items_step ),
			'steps'    => $steps_out,
			'shift'    => $shift_out,
		);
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
	 * Whether a copper reading at or above the floor was logged in a water
	 * after a day (up to today).
	 *
	 * @param array  $pool  Rows by day.
	 * @param string $after Y-m-d.
	 * @param string $today Site date.
	 * @param float  $floor Floor.
	 * @return bool
	 */
	private static function back_at_level( array $pool, $after, $today, $floor ) {
		foreach ( $pool as $date => $rows ) {
			if ( strcmp( (string) $date, (string) $after ) <= 0 || strcmp( (string) $date, (string) $today ) > 0 ) {
				continue;
			}
			foreach ( $rows as $row ) {
				if ( 'copper' === (string) ( $row['kind'] ?? '' ) && isset( $row['value'] ) && is_numeric( $row['value'] ) && 'ok' === Protocol::copper_state( (float) $row['value'], $floor ) ) {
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
	 * @param string $due   The due day it is about.
	 * @return array
	 */
	private static function run_item( array $water, $med, array $rule, array $walk, $due ) {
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
		if ( 'last_day' === $walk['state'] ) {
			/* translators: 1: water, 2: medication, 3: dose number, 4: doses in a run, 5: date */
			$text = sprintf( __( '%1$s · %2$s dose %3$d of %4$d was due %5$s and is not logged. Today is the last day this run holds; the doses after it move one day later.', 'fishotel-misc-plugin' ), $where, $label, (int) $walk['n'], $needed, \FisHotel\Misc\Dates::us( $due ) );
		} elseif ( '' === (string) $walk['last'] ) {
			/* translators: 1: water, 2: medication, 3: doses in a run, 4: date, 5: doses after the first, 6: "every other day" */
			$text = sprintf( __( '%1$s · %2$s dose 1 of %3$d was due %4$s and is not logged. The next dose starts the run: it and %5$d more, %6$s.', 'fishotel-misc-plugin' ), $where, $label, $needed, \FisHotel\Misc\Dates::us( $due ), $needed - 1, self::every_words( (int) $rule['gap'], (int) $rule['slack'] ) );
		} elseif ( empty( $rule['late_red'] ) ) {
			/* translators: 1: water, 2: medication, 3: dose number, 4: last day it held, 5: days, 6: last dose, 7: gap, 8: slack */
			$text = sprintf( __( '%1$s · %2$s: dose %3$d was due by %4$s (%5$d days after %6$s). The next dose counts as a new first dose; another follows %7$d to %8$d days after it.', 'fishotel-misc-plugin' ), $where, $label, $in_run + 1, \FisHotel\Misc\Dates::us( Replay::add_days( (string) $walk['last'], (int) $rule['slack'] ) ), (int) $rule['slack'], \FisHotel\Misc\Dates::us( (string) $walk['last'] ), (int) $rule['gap'], (int) $rule['slack'] );
		} else {
			/* translators: 1: water, 2: medication, 3: last dose, 4: doses after the first, 5: "every other day" */
			$text = sprintf( __( '%1$s · %2$s: no dose since %3$s — the run is broken. The next dose starts a new run: it and %4$d more, %5$s.', 'fishotel-misc-plugin' ), $where, $label, \FisHotel\Misc\Dates::us( (string) $walk['last'] ), $needed - 1, self::every_words( (int) $rule['gap'], (int) $rule['slack'] ) );
		}
		return array(
			'id'      => $water['key'] . '|course:' . $med . '|' . $due,
			'water'   => (string) $water['key'],
			'where'   => $where,
			'kind'    => 'run',
			'subject' => 'course:' . $med,
			'due'     => (string) $due,
			'step'    => $label,
			'for'     => '',
			'groups'  => array(),
			'state'   => (string) $walk['state'],
			'med'     => (string) $med,
			'n'       => (int) $walk['n'],
			'needed'  => $needed,
			'red'     => ! empty( $rule['late_red'] ) || 'broken' === $walk['state'] || '' === (string) $walk['last'],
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
	 * @param string  $start  Their QT start (a temporary tank: its first treatment day).
	 * @param array[] $stays  The groups.
	 * @param int[]   $ids    Their stay ids.
	 * @param array   $copper copper_start().
	 * @param string  $today  Site date.
	 * @return array
	 */
	private static function held_item( array $water, $start, array $stays, array $ids, array $copper, $today ) {
		$where = (string) $water['label'];
		$days  = (int) $copper['days'];
		if ( 'temp' === $water['type'] ) {
			$text = $days > 1
				/* translators: 1: tank, 2: date, 3: days */
				? sprintf( __( '%1$s · QT has not started: no copper since %2$s, the tank\'s first treatment day (%3$d days). Nothing else is due until it starts.', 'fishotel-misc-plugin' ), $where, \FisHotel\Misc\Dates::us( $start ), $days )
				/* translators: 1: tank, 2: date */
				: sprintf( __( '%1$s · QT has not started: no copper was logged on %2$s, the tank\'s first treatment day. Nothing else is due until it starts.', 'fishotel-misc-plugin' ), $where, \FisHotel\Misc\Dates::us( $start ) );
		} else {
			$groups = self::groups_text( $stays );
			$text   = $days > 1
				/* translators: 1: water, 2: groups, 3: date, 4: days */
				? sprintf( __( '%1$s · QT has not started for %2$s: no copper since %3$s, their QT start day (%4$d days). Nothing else is due for them until it starts.', 'fishotel-misc-plugin' ), $where, $groups, \FisHotel\Misc\Dates::us( $start ), $days )
				/* translators: 1: water, 2: groups, 3: date */
				: sprintf( __( '%1$s · QT has not started for %2$s: no copper was logged on %3$s, their QT start day. Nothing else is due for them until it starts.', 'fishotel-misc-plugin' ), $where, $groups, \FisHotel\Misc\Dates::us( $start ) );
		}
		return array(
			'id'      => $water['key'] . '|' . self::COPPER_START . '|' . $start,
			'water'   => (string) $water['key'],
			'where'   => $where,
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
}
