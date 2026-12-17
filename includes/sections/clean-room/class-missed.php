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
	 * @param bool   $with_reset   Count "Count missed steps from today" too (false: the plan's own line).
	 * @return string
	 */
	public static function fence( array $option, $water, $template = '', $runs_default = false, $with_reset = true ) {
		$days = array( (string) ( $option['since'] ?? '' ), $with_reset ? (string) ( $option['reset'] ?? '' ) : '' );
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
	 * @param string   $since The install day ('' = none).
	 * @param string   $start The group's day 1.
	 * @param string[] $doses Days of the doses that count for it.
	 * @return string
	 */
	public static function assume_line( $since, $start, array $doses ) {
		if ( ! Replay::is_date( $since ) ) {
			return '';
		}
		foreach ( $doses as $day ) {
			if ( strcmp( (string) $day, (string) $start ) >= 0 && strcmp( (string) $day, (string) $since ) < 0 ) {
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
	public static function members( $extra, $due ) {
		$out = array();
		foreach ( explode( ',', (string) $extra ) as $part ) {
			$part = trim( $part );
			$day  = (string) $due;
			if ( false !== strpos( $part, '@' ) ) {
				list( $part, $day ) = explode( '@', $part, 2 );
			}
			if ( ( ctype_digit( $part ) && (int) $part > 0 ) || ( 's' === substr( $part, 0, 1 ) && ctype_digit( substr( $part, 1 ) ) && strlen( $part ) > 1 ) ) {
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
	 *   (Store::clock_events()), today: string, tz: zone (optional), qt_start_fence: int (optional,
	 *   Replay::state()'s; read from its option when not given)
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
			'shift_why'    => array(),
			'moves'        => array(),
			'course_lines' => array(),
			'count'        => 0,
			'answered'     => array(),
			'todo_steps'   => array(),
			'water_steps'  => array(),
			'held'         => array(),
			'extras'       => array(),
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

		$clocks = array();
		foreach ( $waters as $key => $water ) {
			if ( ! $water['quarantine'] || ! $water['groups'] ) {
				continue;
			}
			$result = self::water( $water, $waters, $pools, $med_doses, $events_by_stay, $by_id, $answers, $option, $today, $look_back, $floor, $tz, $qt_fence );
			foreach ( $result['clocks'] as $clock ) {
				$clocks[] = $clock;
			}
			unset( $result['clocks'] );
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
			if ( 'temp' === $result['type'] && null !== $result['water_steps'] ) {
				$out['water_steps'][ $key ] = $result['water_steps'];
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
			unset( $result['steps'], $result['shift'], $result['shift_why'], $result['todo_steps'], $result['water_steps'], $result['extras'], $result['moves'] );
			$out['waters'][ $key ] = $result;
		}
		// The one-day steps: facts about a water and a day, listed where their groups are now.
		$listed = self::step_lines( $clocks, $waters, $pools, $answers['live'], $option, $today, $look_back, $floor, $tz );
		foreach ( $out['waters'] as $key => $result ) {
			$out['waters'][ $key ]['missed'] = array_merge( $result['missed'], $listed[ $key ] ?? array() );
			foreach ( $out['waters'][ $key ]['missed'] as $item ) {
				$out['items'][] = $item;
			}
		}
		$out['count'] = count( $out['items'] );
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
	 * @return array{room: array, logs: array[], tanks: array[], stays: array[]|null}
	 */
	public static function request( $store, $today, $settings = null, $protocols = null ) {
		if ( ! is_object( $store ) || ! method_exists( $store, 'missed_generation' ) || ! empty( $store->missed_off ) ) {
			return self::read( $store, $today, $settings, $protocols );
		}
		$settings  = is_array( $settings ) ? $settings : Settings::get();
		$protocols = is_array( $protocols ) && isset( $protocols['templates'] ) ? $protocols : Settings::protocols();
		$key       = spl_object_hash( $store ) . '|' . (string) $today . '|' . (string) $store->missed_generation() . '|' . md5( serialize( array( $settings, $protocols, get_option( self::OPTION, null ), get_option( Store::QT_START_FENCE_OPTION, 0 ) ) ) );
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
	 * @return array{room: array, logs: array[], tanks: array[], stays: array[]|null}
	 */
	private static function read( $store, $today, $settings = null, $protocols = null ) {
		$empty = array(
			'room'  => self::room( array() ),
			'logs'  => array(),
			'tanks' => array(),
			'stays' => null,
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
				'today'     => (string) $today,
			)
		);
		return array(
			'room'  => $room,
			'logs'  => (array) ( $history['logs'] ?? array() ),
			'tanks' => $tanks,
			'stays' => $stays,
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
	 * over", "the Metronidazole run is broken" (not dosed again yet), else
	 * "a Metronidazole dose was late".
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
	 * The run medications whose plan fits a water's schedule (pure).
	 *
	 * @param array $water  A water of room() (steps, area).
	 * @param array $option normalize_option().
	 * @return array med => { rule, plan }
	 */
	private static function runs_of( array $water, array $option ) {
		$runs = array();
		$keys = array_merge( Courses::seeded_keys(), array_keys( (array) $option['rules'] ) );
		foreach ( array_values( array_unique( $keys ) ) as $med ) {
			$rule = Courses::rule( (string) $med, $option );
			$plan = null !== $rule ? Courses::plan( (array) $water['steps'], (string) $med, (string) $water['area'], $rule ) : null;
			if ( null !== $plan && $plan['fits'] ) {
				$runs[ (string) $med ] = array(
					'rule' => $rule,
					'plan' => $plan,
				);
			}
		}
		return $runs;
	}

	/**
	 * The doses of a medication that count for a group (pure): those of
	 * the water it stood in on each day, and which of them were the first
	 * of a water it came into (Courses::run(), $arrive).
	 *
	 * @param array[] $timeline  timeline().
	 * @param string  $med       Medication key.
	 * @param array   $med_doses medication => [ [ day, water ], … ].
	 * @return array [ string[] doses, string[] arrive ]
	 */
	private static function clock_doses( array $timeline, $med, array $med_doses ) {
		$doses  = array();
		$arrive = array();
		$stint  = array();
		foreach ( $med_doses[ $med ] ?? array() as $dose ) {
			if ( ! in_array( $dose[1], self::waters_on( $timeline, $dose[0] ), true ) ) {
				continue;
			}
			$doses[] = $dose[0];
			// The first dose of the water it came into (on that day or after): the group now runs on that water's
			// days (Courses::run(), $arrive).
			$came = self::came_into( $timeline, $dose[1], $dose[0] );
			if ( ! isset( $stint[ $dose[1] . '|' . $came ] ) ) {
				$stint[ $dose[1] . '|' . $came ] = true;
				$arrive[]                         = $dose[0];
			}
		}
		return array( $doses, $arrive );
	}

	/**
	 * How many days a temporary tank's finish had moved on a day (pure):
	 * its own clock (its treatment day 1, its own doses), as water() walks
	 * it — for the days a group that has left it stood in it.
	 *
	 * @param array  $water     The tank's water (key, steps, start).
	 * @param array  $med_doses medication => [ [ day, water ], … ].
	 * @param array  $option    normalize_option().
	 * @param string $asof      The day.
	 * @return int
	 */
	private static function tank_shift( array $water, array $med_doses, array $option, $asof ) {
		$start = (string) $water['start'];
		if ( empty( $option['finish_follows'] ) || ! Replay::is_date( $start ) || strcmp( $start, (string) $asof ) > 0 ) {
			return 0;
		}
		$line  = array( array( $start, (string) $water['key'] ) );
		$shift = 0;
		foreach ( self::runs_of( $water, $option ) as $med => $run ) {
			list( $doses, $arrive ) = self::clock_doses( $line, (string) $med, $med_doses );
			$walk                   = Courses::run( $run['rule'], $run['plan'], $start, $doses, (string) $asof, self::assume_line( (string) $option['since'], $start, $doses ), '', '', $arrive );
			$shift                  = max( $shift, (int) $walk['shift'] );
		}
		return $shift;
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
	 * What a group's days in the waters it stood in BEFORE the one it
	 * stands in now say (pure). Each of those stints is judged on its own
	 * water's schedule, as it was on the day the group left it — never on
	 * the schedule of the water it stands in now:
	 *
	 * - shifts: each stint's finish shift then ([ from, left, shift, water ];
	 *   a temporary tank's own), so its one-day steps stay what that water
	 *   asked;
	 * - done: a run that read finished there stays finished (done is done);
	 * - kept: a run of a medication the water it stands in now has no run
	 *   of, from the last water that had it — its red line stays until
	 *   answered (only for a dose due by the day it left: a dose after that
	 *   was never asked), and the shift it had then stays;
	 * - finished: the day it reached the bath and move day of that water
	 *   with every run of it finished — judged for nothing more from then
	 *   (fin_day that day, fin_shift its shift, fin_walks its runs then). The stint in the
	 *   water it stands in now is water()'s own.
	 *
	 * @param array  $clock     A clock (start, timeline).
	 * @param string $key       The water it stands in now.
	 * @param array  $waters    Every water.
	 * @param array  $med_doses medication => [ [ day, water ], … ].
	 * @param array  $option    normalize_option().
	 * @param string $today     Site date.
	 * @param array  $runs      runs_of() of the water it stands in now.
	 * @return array
	 */
	private static function history( array $clock, $key, array $waters, array $med_doses, array $option, $today, array $runs ) {
		$out   = array(
			'shifts'       => array(),
			'done'         => array(),
			'kept'         => array(),
			'finished'     => '',
			'fin_shift'    => 0,
			'fin_day'      => '',
			'fin_walks'    => array(),
		);
		$start = (string) $clock['start'];
		$today = (string) $today;
		if ( ! Replay::is_date( $start ) || strcmp( $start, $today ) > 0 ) {
			return $out;
		}
		$follow  = ! empty( $option['finish_follows'] );
		$since   = (string) $option['since'];
		$line    = (array) $clock['timeline'];
		$entries = array_values( $line );
		$cache   = array();
		$doses   = static function ( $med ) use ( &$cache, $line, $med_doses, $since, $start ) {
			if ( ! isset( $cache[ $med ] ) ) {
				list( $d, $a )  = self::clock_doses( $line, (string) $med, $med_doses );
				$cache[ $med ] = array( $d, $a, self::assume_line( $since, $start, $d ) );
			}
			return $cache[ $med ];
		};
		$cur   = array(); // med => { rule, plan, water, until, walk (as of the day it left) }
		$shift = static function () use ( &$cur, &$out, $follow ) {
			$max = 0;
			foreach ( $cur as $med => $c ) {
				$max = max( $max, (int) ( isset( $out['done'][ $med ] ) ? $out['done'][ $med ]['shift'] : $c['walk']['shift'] ) );
			}
			return $follow ? $max : 0;
		};
		foreach ( $entries as $i => $entry ) {
			$w    = (string) $entry[1];
			$from = (string) $entry[0];
			$left = isset( $entries[ $i + 1 ] ) ? (string) $entries[ $i + 1 ][0] : '';
			if ( strcmp( $from, $today ) > 0 ) {
				break;
			}
			$now = '' === $left;
			if ( ( ! $now && strcmp( $left, $start ) <= 0 ) || empty( $waters[ $w ]['quarantine'] ) ) {
				continue; // Left before its QT start, or no quarantine water.
			}
			if ( 'temp' === $waters[ $w ]['type'] ) {
				if ( ! $now ) {
					$out['shifts'][] = array( $from, $left, self::tank_shift( $waters[ $w ], $med_doses, $option, $left ), $w );
				}
				continue; // A temporary tank's runs are its own clock's.
			}
			if ( $now ) {
				break; // The water it stands in now: water() walks it.
			}
			$asof = $left;
			$seg  = self::runs_of( $waters[ $w ], $option );
			foreach ( $cur as $med => $c ) {
				// A run of an earlier water that this one has none of, finished meanwhile (a dose given here): done.
				if ( ! isset( $seg[ $med ] ) && ! isset( $out['done'][ $med ] ) ) {
					list( $d, $a, $as ) = $doses( $med );
					$then               = Courses::run( $c['rule'], $c['plan'], $start, $d, $asof, $as, '', '', $a );
					if ( 'done' === $then['state'] ) {
						$out['done'][ $med ] = $then;
					}
				}
			}
			foreach ( $seg as $med => $run ) {
				list( $d, $a, $as ) = $doses( $med );
				$walk               = Courses::run( $run['rule'], $run['plan'], $start, $d, $asof, $as, '', '', $a );
				if ( 'done' === $walk['state'] && ! isset( $out['done'][ $med ] ) ) {
					$out['done'][ $med ] = $walk;
				}
				$cur[ $med ]         = array(
					'rule'  => $run['rule'],
					'plan'  => $run['plan'],
					'water' => $w,
					'until' => $left,
					'walk'  => $walk,
				);
				$seg[ $med ]['walk'] = $walk;
			}
			$days = $shift();
			$all  = true;
			foreach ( $seg as $med => $run ) {
				$days = $follow ? max( $days, (int) ( isset( $out['done'][ $med ] ) ? $out['done'][ $med ]['shift'] : $run['walk']['shift'] ) ) : 0;
				$all  = $all && ( isset( $out['done'][ $med ] ) || 'done' === $run['walk']['state'] );
			}
			$move = self::end_day( (array) $waters[ $w ]['steps'] );
			$fin  = $move > 0 && $all ? Replay::add_days( $start, $move - 1 + $days ) : '';
			$out['shifts'][] = array( $from, $left, $days, $w );
			if ( '' !== $fin && strcmp( $fin, $asof ) < 0 ) {
				// It reached that water's bath and move day with every run of it finished, and ended that day there (a
				// day it moved on is the next water's): done is done.
				$out['finished']  = self::latest( array( $fin, $from ) );
				$out['fin_shift'] = $days;
				$out['fin_day']   = $fin;
				foreach ( $cur as $med => $c ) {
					list( $d, $a, $as ) = $doses( $med );
					$then               = Courses::run( $c['rule'], $c['plan'], $start, $d, $out['finished'], $as, '', '', $a );
					$out['fin_walks'][ $med ] = $out['done'][ $med ] ?? ( 'done' === $then['state'] ? $then : $c['walk'] );
				}
				break;
			}
		}
		// The runs the water it stands in now has none of (any, once it finished): kept from the last water that had them.
		foreach ( $cur as $med => $c ) {
			if ( isset( $runs[ $med ] ) && '' === $out['finished'] ) {
				continue;
			}
			list( $d, $a, $as ) = $doses( $med );
			$walk               = Courses::run( $c['rule'], $c['plan'], $start, $d, $today, $as, '', '', $a );
			$days               = 'done' === $walk['state'] ? (int) $walk['shift'] : (int) $c['walk']['shift']; // Finished since: as it finished.
			if ( isset( $out['done'][ $med ] ) ) {
				$walk = $out['done'][ $med ];
				$days = (int) $walk['shift'];
			} elseif ( 'done' !== $walk['state'] ) {
				// What that water asked by the day it left, read on today: a dose it missed there is red as it
				// would be there (on its last day, then broken); a dose due after it left was never asked.
				$until = static function ( array $days ) use ( $c ) {
					return array_values( array_filter( $days, static function ( $day ) use ( $c ) {
						return strcmp( (string) $day, (string) $c['until'] ) <= 0;
					} ) );
				};
				$walk = Courses::run( $c['rule'], $c['plan'], $start, $until( $d ), $today, $as, '', '', $until( $a ) );
				if ( ! in_array( $walk['state'], array( 'last_day', 'broken' ), true ) || strcmp( (string) $walk['next_due'], (string) $c['until'] ) > 0 ) {
					$walk = $c['walk']; // Nothing it was asked for in that water is missed: as it stood when it left.
				}
			}
			$out['kept'][ $med ] = array(
				'rule'  => $c['rule'],
				'plan'  => $c['plan'],
				'water' => $c['water'],
				'until' => $c['until'],
				'walk'  => $walk,
				'shift' => $follow ? $days : 0,
			);
		}
		return $out;
	}

	/**
	 * One quarantine water's part of room() (pure): the groups that stand
	 * in it now — their copper start, their runs (walked on the plan of
	 * this water), the finish shift, the steps they run today, and the red
	 * lines of their runs and of their copper start. The one-day steps are
	 * worked out for the whole room afterwards (step_lines()): they are
	 * facts about a water and a day, wherever the groups are now.
	 *
	 * Two lines per group. The ALERT line (the install day, "Count missed
	 * steps from today", a schedule change, the day the group was first
	 * entered, the day its day 1 last changed — day_one_changed(); never a
	 * later bag or a day retyped to the same day; the day an answer ended
	 * its hold) only decides which one-day steps are LISTED (a run's red
	 * line: only the button). The ASSUMPTION line is the install day and
	 * nothing else (assume_line()), the only one a run's walk sees
	 * (Courses::run()). So nothing pressed ever changes a walk, a shift or
	 * a finish day; it only takes lines out of the red box.
	 *
	 * An alert is a fact about a group, never keyed by the water it stands
	 * in now: a run's red line is (group, medication, kind, the due day
	 * missed) and the copper start (group, QT start); an answer is stored
	 * for each group of the line it answered (answers()['facts']). Lines
	 * are for reading: the run facts of one medication and kind of the
	 * groups in this water share one line (its day the earliest); groups
	 * held from one day, judged in one water, that moved together share
	 * one line.
	 *
	 * @param array  $water          The water (key, type, label, area, steps, template, runs_default, start, setup, groups).
	 * @param array  $waters         Every water of the room (key => the same shape).
	 * @param array  $pools          Every water's rows by day (water => day => rows).
	 * @param array  $med_doses      medication => [ [ day, water ], … ] (every water).
	 * @param array  $events_by_stay Stay id => events.
	 * @param array  $by_id          Tanks by id.
	 * @param array  $answers        answers() (live, facts).
	 * @param array  $option         normalize_option().
	 * @param string $today          Site date.
	 * @param string $look_back      today − LOOK_BACK (one-day steps only).
	 * @param float  $floor          Copper floor.
	 * @param mixed  $tz             Zone.
	 * @param int    $qt_fence       Replay::state()'s qt_start_fence (day_one_changed()).
	 * @return array
	 */
	private static function water( array $water, array $waters, array $pools, array $med_doses, array $events_by_stay, array $by_id, array $answers, array $option, $today, $look_back, $floor, $tz, $qt_fence = 0 ) {
		$key      = (string) $water['key'];
		$live     = (array) $answers['live'];
		$facts    = (array) $answers['facts'];
		$slot     = 'temp' === $water['type'];
		$steps    = (array) $water['steps'];
		$fence    = self::fence( $option, $key, (string) $water['template'], ! empty( $water['runs_default'] ) );
		$move_day = Line_Dates::move_day( $steps );
		$runs     = self::runs_of( $water, $option );
		unset( $look_back, $floor );

		// The clocks: each group on its own QT start; a temporary tank on its setup's start (and, for the days its
		// groups stood in a Spa before, each group on its own: 'shadow', one-day steps only).
		$clocks  = array();
		$shadows = array();
		$personal = static function ( array $stay ) use ( $events_by_stay, $by_id, $today, $tz, $key, $qt_fence ) {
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
			return array(
				'id'       => (int) $stay['id'],
				'member'   => (string) (int) $stay['id'],
				'stays'    => array( (int) $stay['id'] ),
				'groups'   => array( $stay ),
				'start'    => $start,
				'personal' => self::latest( array( self::first_known( $events, $tz, $events_by_stay ), self::day_one_changed( $stay, $events, $today, $tz, $qt_fence ) ) ),
				'timeline' => $line,
				'water'    => $key,
				'slot'     => false,
			);
		};
		if ( $slot ) {
			$setup    = (array) $water['setup'];
			$known    = self::latest( array( self::site_day( (string) ( $setup['updated_at'] ?? '' ), $tz ), self::site_day( (string) ( $setup['created_at'] ?? '' ), $tz ) ) );
			$ids      = array_map( 'intval', array_column( $water['groups'], 'id' ) );
			$clocks[] = array(
				'id'       => 0,
				'member'   => $key,
				'stays'    => $ids,
				'groups'   => $water['groups'],
				'start'    => (string) $water['start'],
				'personal' => $known,
				'timeline' => array( array( (string) $water['start'], $key ) ),
				'water'    => $key,
				'slot'     => true,
			);
			foreach ( $water['groups'] as $stay ) {
				$own                                     = $personal( $stay );
				$clocks[0]['lines'][ (int) $stay['id'] ] = $own['timeline']; // Which of them stood in the tank on a day.
				if ( empty( $stay['qt_waiting'] ) ) {
					$shadows[] = $own + array( 'shadow' => true );
				}
			}
		} else {
			foreach ( $water['groups'] as $stay ) {
				if ( ! empty( $stay['qt_waiting'] ) ) {
					continue; // Its QT start is still to come: nothing of it is judged.
				}
				$clocks[] = $personal( $stay );
			}
		}

		// Each group's days in the waters it stood in before this one, judged on their own schedules (history()).
		foreach ( $clocks as $at => $clock ) {
			if ( ! $clock['slot'] ) {
				$clocks[ $at ]['hist'] = self::history( $clock, $key, $waters, $med_doses, $option, $today, $runs );
			}
		}
		foreach ( $shadows as $at => $clock ) {
			$shadows[ $at ]['hist'] = self::history( $clock, $key, $waters, $med_doses, $option, $today, array() );
		}

		$held   = array();
		$judged = array();
		$old    = array();
		foreach ( $clocks as $clock ) {
			if ( ! Replay::is_date( $clock['start'] ) || strcmp( $clock['start'], $today ) > 0 ) {
				continue;
			}
			$cs = self::start_check( $clock, $slot ? array( $key => $water ) + $waters : $waters, $pools, $facts, $option, $today );
			if ( is_array( $cs ) && 'held' === $cs['state'] ) {
				$clock['copper'] = $cs;
				$held[]          = $clock;
				continue;
			}
			if ( is_array( $cs ) && 'old' === $cs['state'] ) {
				$old[] = $clock; // Started longer ago than the log is read: judged for nothing.
				continue;
			}
			$clock['answered_on'] = is_array( $cs ) && 'answered' === $cs['state'] ? (string) $cs['on'] : '';
			// "QT starts today" answered with no copper: the day-1 copper step is due that day like any step.
			$clock['cu_judged'] = is_array( $cs ) && 'answered' === $cs['state'] && 'started' === $cs['verb'] && (string) $cs['on'] === (string) $clock['start'];
			$judged[]           = $clock;
		}
		if ( $slot && $held ) {
			// The tank has not started: it holds the groups whose QT starts with it. A group that started on its own
			// before it came in (its copper start in other water, copper in or answered) is not held again by the
			// tank: nothing of it is judged here until the tank starts.
			foreach ( $shadows as $clock ) {
				$cs = self::start_check( $clock, array( $key => $water ) + $waters, $pools, $facts, $option, $today );
				$in = self::came_into( $clock['timeline'], $key, $today );
				if ( ( null === $cs || 'answered' === ( $cs['state'] ?? '' ) ) && '' !== $in && strcmp( (string) $clock['start'], $in ) < 0 ) {
					$held[0]['stays']  = array_values( array_diff( $held[0]['stays'], array( (int) $clock['id'] ) ) );
					$held[0]['groups'] = array_values( array_filter( $held[0]['groups'], static function ( $stay ) use ( $clock ) {
						return (int) $stay['id'] !== (int) $clock['id'];
					} ) );
				}
			}
			if ( ! $held[0]['stays'] ) {
				$held = array();
			}
		}
		if ( $slot && $judged ) {
			// A group held before it came into the tank (no copper on its own QT start, unanswered) stays held in
			// it, in a line of its own, until it is answered; the tank runs on for the others. (When the tank itself
			// is held, its one line is for all of them.)
			foreach ( $shadows as $at => $clock ) {
				if ( ! Replay::is_date( $clock['start'] ) || strcmp( $clock['start'], $today ) > 0 ) {
					continue;
				}
				$cs = self::start_check( $clock, array( $key => $water ) + $waters, $pools, $facts, $option, $today );
				if ( ! is_array( $cs ) || 'held' !== $cs['state'] || $key === (string) $cs['water'] ) {
					continue; // Started — or judged in this tank, whose own clock says it.
				}
				$clock['copper'] = $cs;
				$held[]          = $clock;
				unset( $shadows[ $at ] );
				$judged[0]['stays']  = array_values( array_diff( $judged[0]['stays'], array( (int) $clock['id'] ) ) );
				$judged[0]['groups'] = array_values( array_filter( $judged[0]['groups'], static function ( $stay ) use ( $clock ) {
					return (int) $stay['id'] !== (int) $clock['id'];
				} ) );
			}
			if ( ! $judged[0]['stays'] ) {
				$judged = array(); // Every group in it is held: nothing of the tank is judged for them.
			}
		}

		// The runs: each clock's own walk, on the doses of the water it stood in each day; one that has no
		// dose yet joins the water's rhythm. A group that finished in a water it stood in before is judged for
		// nothing more (done is done): its runs stay as they were then.
		$walks = array();
		$kept  = array(); // med => at => the day it left the water whose run it was (its red line: a dose due by then).
		$rules = array();
		foreach ( $runs as $med => $run ) {
			$rules[ $med ] = $run['rule'];
			foreach ( $judged as $at => $clock ) {
				list( $doses, $arrive )          = self::clock_doses( $clock['timeline'], (string) $med, $med_doses );
				$judged[ $at ]['doses'][ $med ]  = $doses;
				$judged[ $at ]['arrive'][ $med ] = $arrive;
				$judged[ $at ]['assume'][ $med ] = self::assume_line( (string) $option['since'], $clock['start'], $doses );
				$hist                            = $clock['hist'] ?? null;
				if ( null !== $hist && '' !== $hist['finished'] ) {
					// Finished: what it missed before stays red; else done as it was, or nothing at all.
					$then = $hist['kept'][ $med ]['walk'] ?? null;
					if ( null === $then || ! in_array( $then['state'], array( 'last_day', 'broken' ), true ) ) {
						$then = $hist['fin_walks'][ $med ] ?? null;
						$then = null !== $then && 'done' === $then['state'] ? $then : self::idle_walk( $run['rule'], $run['plan'], $clock['start'] );
					} else {
						$kept[ $med ][ $at ] = (string) $hist['kept'][ $med ]['until'];
					}
					$walks[ $med ][ $at ] = $then;
					continue;
				}
				$walks[ $med ][ $at ] = Courses::run( $run['rule'], $run['plan'], $clock['start'], $doses, $today, $judged[ $at ]['assume'][ $med ], '', '', $arrive );
			}
		}
		// Done is done: a run that read finished in a water the group stood in before stays finished here.
		$done = array();
		foreach ( $runs as $med => $run ) {
			foreach ( $judged as $at => $clock ) {
				if ( isset( $clock['hist']['done'][ $med ] ) && '' === $clock['hist']['finished'] && 'done' !== $walks[ $med ][ $at ]['state'] ) {
					$done[ $med ][ $at ]  = $clock['hist']['done'][ $med ];
					$walks[ $med ][ $at ] = $clock['hist']['done'][ $med ];
				}
			}
		}
		// The runs of a medication this water has none of, kept from the water the group last stood in that had it.
		$extra_runs = array();
		foreach ( $judged as $at => $clock ) {
			foreach ( (array) ( $clock['hist']['kept'] ?? array() ) as $med => $k ) {
				if ( isset( $runs[ $med ] ) ) {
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
				$finished = '' !== ( $clock['hist']['finished'] ?? '' );
				$walk     = $walks[ $med ][ $at ];
				if ( array() === $walk['counted'] && ! $finished ) {
					$join  = '';
					$first = Replay::add_days( $clock['start'], (int) $run['plan']['days'][0] - 1 );
					foreach ( $walks[ $med ] as $other => $theirs ) {
						if ( $other === $at || ! in_array( $theirs['state'], array( 'upcoming', 'due', 'last_day' ), true ) || array() === $theirs['counted'] || isset( $kept[ $med ][ $other ] ) ) {
							continue;
						}
						$next = strcmp( $theirs['next_due'], $clock['start'] ) < 0 ? $clock['start'] : $theirs['next_due'];
						if ( Courses::apart( $first, $next ) <= (int) $run['rule']['slack'] - (int) $run['rule']['gap'] && ( '' === $join || strcmp( $next, $join ) < 0 ) ) {
							$join = $next;
						}
					}
					if ( '' !== $join ) {
						$walks[ $med ][ $at ] = Courses::run( $run['rule'], $run['plan'], $clock['start'], $judged[ $at ]['doses'][ $med ], $today, $judged[ $at ]['assume'][ $med ], $join, '', $judged[ $at ]['arrive'][ $med ] );
					}
				}
				if ( ! empty( $option['finish_follows'] ) && ! $finished ) {
					if ( (int) $walks[ $med ][ $at ]['shift'] > (int) ( $shift[ $at ] ?? 0 ) ) {
						$why[ $at ] = self::moved_why( $med, $walks[ $med ][ $at ] ); // Why the finish moved (Past_Due's finish_after_ready).
					}
					$shift[ $at ] = max( $shift[ $at ] ?? 0, (int) $walks[ $med ][ $at ]['shift'] );
				}
			}
		}
		foreach ( $judged as $at => $clock ) {
			$hist = $clock['hist'] ?? null;
			if ( null === $hist ) {
				continue;
			}
			if ( '' !== $hist['finished'] ) {
				// Its bath and move day stays the day it finished (this schedule's own move day may be another).
				$shift[ $at ] = $move_day > 0 ? max( 0, Courses::apart( Replay::add_days( $clock['start'], $move_day - 1 ), (string) $hist['fin_day'] ) ) : (int) $hist['fin_shift'];
				continue;
			}
			foreach ( $hist['kept'] as $med => $k ) {
				if ( (int) $k['shift'] > (int) ( $shift[ $at ] ?? 0 ) ) {
					$why[ $at ]   = self::moved_why( $med, $k['walk'] );
					$shift[ $at ] = (int) $k['shift'];
				}
			}
		}
		// Extras are listed before the (moved) finish only.
		$out_runs = array();
		foreach ( $runs as $med => $run ) {
			$out_runs[ $med ]['per_group'] = array();
			foreach ( $judged as $at => $clock ) {
				if ( $move_day > 0 && ! isset( $done[ $med ][ $at ] ) && '' === ( $clock['hist']['finished'] ?? '' ) ) {
					$finish               = Replay::add_days( $clock['start'], $move_day - 1 + ( $shift[ $at ] ?? 0 ) );
					$walks[ $med ][ $at ] = Courses::run( $run['rule'], $run['plan'], $clock['start'], $judged[ $at ]['doses'][ $med ], $today, $judged[ $at ]['assume'][ $med ], self::join_of( $walks[ $med ][ $at ] ), $finish, $judged[ $at ]['arrive'][ $med ] );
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
			foreach ( $kept[ $med ] as $at => $until ) {
				foreach ( $judged[ $at ]['stays'] as $stay_id ) {
					$out_runs[ $med ]['per_group'][ $stay_id ] = $walks[ $med ][ $at ];
				}
			}
			$out_runs[ $med ]['rule'] = $rules[ $med ];
			$out_runs[ $med ]['plan'] = $info['plan'];
			$out_runs[ $med ]['kept'] = true; // Not this water's run: the water the group stood in before.
		}

		// The bath and the move day a shift puts in force, said as soon as it moves (planned → now).
		$bath = array();
		foreach ( $judged as $at => $clock ) {
			if ( $move_day > 0 && (int) ( $shift[ $at ] ?? 0 ) > 0 ) {
				$planned     = Replay::add_days( $clock['start'], $move_day - 1 );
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
		$water_out  = null;
		$extras_out = array();
		foreach ( $held as $clock ) {
			// A held group is fed; nothing else is due for it until its QT starts.
			$fed = self::feed_only( $steps );
			foreach ( $clock['stays'] as $stay_id ) {
				$todo_out[ $stay_id ] = $fed;
			}
			if ( $slot ) {
				$water_out = $fed;
			}
		}
		$step_clocks = array();
		foreach ( $judged as $at => $clock ) {
			$eff       = self::effective_steps( $steps, array_keys( $runs ), $shift[ $at ] ?? 0, $move_day );
			$day_walks = array();
			foreach ( $runs as $med => $run ) {
				// A group that finished in a water before this one is asked for no dose of a run here.
				$day_walks[ $med ] = '' !== ( $clock['hist']['finished'] ?? '' ) ? self::idle_walk( $run['rule'], $run['plan'], $clock['start'] ) : $walks[ $med ][ $at ];
			}
			$now = self::today_steps( $steps, $runs, $day_walks, $clock['start'], $today, (int) ( $shift[ $at ] ?? 0 ), $move_day, $key, $live );
			foreach ( $runs as $med => $run ) {
				foreach ( self::run_lines_today( (string) $med, $run['rule'], $run['plan'], $day_walks[ $med ], $clock['start'], $today, $key, $live ) as $line ) {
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
			if ( $slot ) {
				$water_out = $now;
			}
			// A group that reached its bath and move day with every run finished is judged for nothing more.
			$all = true;
			foreach ( $runs as $med => $run ) {
				$all = $all && 'done' === $walks[ $med ][ $at ]['state'];
			}
			$end      = self::end_day( $steps );
			$finish   = $end > 0 ? Replay::add_days( $clock['start'], $end - 1 + (int) ( $shift[ $at ] ?? 0 ) ) : '';
			$finished = $all && '' !== $finish && strcmp( $today, $finish ) >= 0 ? $finish : '';
			if ( '' !== ( $clock['hist']['finished'] ?? '' ) ) {
				$finished = (string) $clock['hist']['finished']; // Finished in a water it stood in before.
			}
			$step_clocks[] = $clock + array(
				'shift'    => (int) ( $shift[ $at ] ?? 0 ),
				'shifts'   => (array) ( $clock['hist']['shifts'] ?? array() ),
				'finished' => $finished,
			);
		}
		foreach ( $shadows as $clock ) {
			$step_clocks[] = $clock + array(
				'shift'       => 0,
				'shifts'      => (array) ( $clock['hist']['shifts'] ?? array() ),
				'answered_on' => '',
				'cu_judged'   => false,
				'finished'    => (string) ( $clock['hist']['finished'] ?? '' ),
			);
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
				$walk = $walks[ $med ][ $at ];
				// A late dose is red where the rule says so; a missed FIRST dose always is (the second dose's
				// grace, such as the fluke treatment's day 7, is about the gap after a dose, not the first).
				$late = 'last_day' === $walk['state'] && ( ! empty( $info['rule']['late_red'] ) || '' === (string) $walk['last'] );
				if ( ! $late && 'broken' !== $walk['state'] ) {
					continue;
				}
				if ( isset( $kept[ $med ][ $at ] ) && strcmp( (string) $walk['next_due'], $kept[ $med ][ $at ] ) > 0 ) {
					continue; // Due after it left the water that runs it: never asked.
				}
				if ( Replay::is_date( $reset ) && strcmp( (string) $walk['last_ok'], $reset ) < 0 ) {
					continue; // "Count missed steps from today": not listed (the walk itself is untouched).
				}
				$subject = ( 'broken' === $walk['state'] ? 'broken:' : 'course:' ) . $med;
				$due     = (string) $walk['next_due'];
				$answer  = $facts[ $clock['member'] . '|' . $subject . '|' . $due ] ?? null;
				if ( null !== $answer && in_array( $answer['verb'], array( 'skip', 'late' ), true ) ) {
					continue; // Answered for this group (another group's answer is never this one's).
				}
				$cands[ $walk['state'] ][] = array(
					'walk'  => $walk,
					'at'    => $at,
					'due'   => $due,
					'stood' => $slot ? $key : self::water_on( $clock['timeline'], $due ),
				);
			}
			foreach ( array( 'broken', 'last_day' ) as $state ) {
				if ( ! $cands[ $state ] ) {
					continue;
				}
				$rep = $cands[ $state ][0];
				foreach ( $cands[ $state ] as $cand ) {
					if ( strcmp( (string) $cand['due'], (string) $rep['due'] ) < 0 ) {
						$rep = $cand;
					}
				}
				$members = array();
				$groups  = array();
				$baths   = array();
				$one     = true; // One due day, one water that day, set up for quarantine: "log it now" writes there.
				foreach ( $cands[ $state ] as $cand ) {
					$clock                        = $judged[ $cand['at'] ];
					$members[ $clock['member'] ] = (string) $cand['due'];
					foreach ( $clock['stays'] as $stay_id ) {
						$groups[] = (int) $stay_id;
					}
					if ( isset( $bath[ $cand['at'] ] ) ) {
						$baths[ $bath[ $cand['at'] ]['now'] ] = true;
					}
					$one = $one && $cand['due'] === $rep['due'] && $cand['stood'] === $rep['stood'];
				}
				// The water of that day doses it too (its own schedule): it is named, and "log it now" writes there.
				$doses_it = isset( $waters[ $rep['stood'] ] ) && ( $rep['stood'] === $key || isset( self::runs_of( $waters[ $rep['stood'] ], $option )[ $med ] ) );
				$one      = $one && $doses_it && ! empty( $waters[ $rep['stood'] ]['quarantine'] );
				if ( $slot ) {
					foreach ( (array) ( $judged[ $rep['at'] ]['lines'] ?? array() ) as $line ) {
						$one = $one && in_array( $key, self::waters_on( $line, (string) $rep['due'] ), true ); // Each group of the tank was in it that day.
					}
				}
				ksort( $baths );
				$subject        = ( 'broken' === $state ? 'broken:' : 'course:' ) . $med;
				$there          = $rep['stood'] !== $key && $doses_it ? (string) $waters[ $rep['stood'] ]['label'] : '';
				$item           = self::run_item( $water, $med, $info['rule'], $rep['walk'], (string) $rep['due'], $subject, $rep['stood'] === $key, array_keys( $baths ), $there );
				$item['groups'] = array_values( array_unique( $groups ) );
				$item['members'] = $members;
				$item['log_ok'] = $one;
				$item['at']     = $one ? (string) $rep['stood'] : $key;
				$item['at_where'] = $one && isset( $waters[ $rep['stood'] ] ) ? (string) $waters[ $rep['stood'] ]['label'] : (string) $water['label'];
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
			foreach ( $list as $clock ) {
				foreach ( $clock['groups'] as $stay ) {
					$stays[] = $stay;
				}
				foreach ( $clock['stays'] as $stay_id ) {
					$ids[] = $stay_id;
				}
				$members[] = $clock['member'];
			}
			sort( $members );
			$cs   = $list[0]['copper'];
			$item = self::held_item( $water, (string) $cs['day'], $stays, $ids, $cs, $today, (string) $list[0]['start'], $waters[ $cs['water'] ] ?? $water, $members[0], $slot && in_array( $key, $members, true ) );
			$item['members']  = $members;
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
			'fence'       => $fence,
			'held'        => $held_ids,
			'courses'     => $out_runs,
			'missed'      => array_merge( $items_run, $items_held ),
			'steps'       => $steps_out,
			'shift'       => $shift_out,
			'shift_why'   => $why_out,
			'moves'       => $moves_out,
			'todo_steps'  => $todo_out,
			'water_steps' => $water_out,
			'extras'      => array_values( $extras_out ),
			'clocks'      => $step_clocks,
		);
	}

	/**
	 * The one-day steps missed in the room (pure): what a water's To do
	 * asked on a day and nobody logged — a fact about that water and day
	 * (its key: the water of the DUE day, the step, the day), whoever
	 * stood there. Each group is walked through its own days, in the water
	 * it stood in each day (the water it ended the day in), on that
	 * water's schedule; a temporary tank on its own clock. A fact stays
	 * listed until it is answered or logged, while one of its groups is
	 * in quarantine, for LOOK_BACK days; a move changes nothing. It is
	 * listed under the water one of its groups stands in now (its own
	 * water when one does), and its words name the water of the day when
	 * that is another one.
	 *
	 * @param array[] $clocks  Every judged clock of the room (water(): 'clocks').
	 * @param array   $waters  Every water.
	 * @param array   $pools   Every water's rows by day.
	 * @param array   $live    answers()['live'].
	 * @param array   $option  normalize_option().
	 * @param string  $today   Site date.
	 * @param string  $look_back today − LOOK_BACK.
	 * @param float   $floor   Copper floor.
	 * @param mixed   $tz      Zone.
	 * @return array<string, array[]> listing water => items.
	 */
	private static function step_lines( array $clocks, array $waters, array $pools, array $live, array $option, $today, $look_back, $floor, $tz ) {
		$order = array_flip( array_keys( $waters ) );
		$judge = array();
		$get   = static function ( $v, $shift, $with_cu ) use ( &$judge, $waters, $option ) {
			$k = $v . '|' . (int) $shift . '|' . ( $with_cu ? 1 : 0 );
			if ( ! isset( $judge[ $k ] ) ) {
				$meta  = $waters[ $v ];
				$steps = (array) $meta['steps'];
				$cu    = self::copper_start_step( $steps, (string) $meta['area'] );
				$list  = array();
				foreach ( self::effective_steps( $steps, array_keys( self::runs_of( $meta, $option ) ), $shift, Line_Dates::move_day( $steps ) ) as $step ) {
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
			for ( $date = self::latest( array( $clock['start'], $look_back ) ); '' !== $date && strcmp( $date, $today ) < 0; $date = Replay::add_days( $date, 1 ) ) {
				if ( '' !== (string) ( $clock['finished'] ?? '' ) && strcmp( $date, (string) $clock['finished'] ) > 0 ) {
					break; // Its bath and move day came with every run finished: nothing after it is judged.
				}
				$v = $clock['slot'] ? (string) $clock['water'] : self::water_on( $clock['timeline'], $date );
				if ( ! isset( $waters[ $v ] ) || empty( $waters[ $v ]['quarantine'] ) ) {
					continue;
				}
				$tank = 'temp' === $waters[ $v ]['type'];
				if ( $tank && ! $clock['slot'] && ! empty( $clock['shadow'] ) ) {
					continue; // Its tank's own clock says the tank's days.
				}
				$start = $tank ? (string) $waters[ $v ]['start'] : (string) $clock['start'];
				$alert = self::latest( array( self::fence( $option, $v, (string) $waters[ $v ]['template'], ! empty( $waters[ $v ]['runs_default'] ) ), $clock['personal'], $clock['answered_on'], $start ) );
				if ( $tank && ! $clock['slot'] ) {
					$setup = (array) $waters[ $v ]['setup'];
					$alert = self::latest( array( $alert, self::site_day( (string) ( $setup['updated_at'] ?? '' ), $tz ), self::site_day( (string) ( $setup['created_at'] ?? '' ), $tz ) ) );
				}
				if ( strcmp( $date, $alert ) < 0 ) {
					continue;
				}
				// The groups the fact is about: those that stood in that water that day (a temporary tank's own clock
				// carries every group in it now; one that came in later was not there).
				$stood = array();
				foreach ( $clock['stays'] as $stay_id ) {
					if ( ! $clock['slot'] || ! isset( $clock['lines'][ $stay_id ] ) || in_array( $v, self::waters_on( $clock['lines'][ $stay_id ], $date ), true ) ) {
						$stood[] = (int) $stay_id;
					}
				}
				if ( ! $stood ) {
					continue; // None of the groups in it now stood there that day.
				}
				$dn                            = (int) Replay::day_number( $start, $date );
				$days_on[ $v ][ $date ][ $dn ] = true;
				// The finish shift of THAT water then (a stint before the water it stands in now, a temporary tank's own).
				$days = (int) $clock['shift'];
				foreach ( (array) ( $clock['shifts'] ?? array() ) as $stint ) {
					if ( $v === (string) $stint[3] && strcmp( (string) $stint[0], $date ) <= 0 && strcmp( $date, (string) $stint[1] ) < 0 ) {
						$days = (int) $stint[2];
					}
				}
				$items                         = self::day_items( $get( $v, $days, ! empty( $clock['cu_judged'] ) ), $dn, (string) $waters[ $v ]['area'], $pools[ $v ][ $date ] ?? array(), $date, $tank );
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
							'now'    => array(),
						);
					}
					$candidate[ $id ]['days'][ $dn ]                         = true;
					$candidate[ $id ]['now'][ (string) $clock['water'] ] = true;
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
			// Listed where one of its groups stands now: its own water when one does.
			$now = array_keys( $c['now'] );
			usort(
				$now,
				static function ( $a, $b ) use ( $order ) {
					return ( $order[ $a ] ?? 0 ) - ( $order[ $b ] ?? 0 );
				}
			);
			$list            = isset( $c['now'][ $v ] ) ? $v : (string) $now[0];
			$out[ $list ][] = self::step_item( $waters[ $list ], $kind, $subject, $item['label'], $date, $for, array_values( array_unique( $c['groups'] ) ), $waters[ $v ] ) + array( 'step_kind' => (string) $item['kind'] );
		}
		return $out;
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
		$answer = $facts[ $clock['member'] . '|' . self::COPPER_START . '|' . $start ] ?? null;
		if ( null !== $answer && in_array( $answer['verb'], array( 'hadcu', 'started' ), true ) ) {
			return array(
				'state' => 'answered',
				'on'    => (string) $answer['day'],
				'verb'  => (string) $answer['verb'],
			);
		}
		// A group that stood in a temporary quarantine tank on the tank's own first day, on or after its QT start,
		// started with the tank when the tank started (copper that day, or its answer): the tank's clock is theirs.
		foreach ( (array) $clock['timeline'] as $entry ) {
			$w = (string) $entry[1];
			if ( empty( $waters[ $w ]['quarantine'] ) || 'temp' !== (string) ( $waters[ $w ]['type'] ?? '' ) || ! empty( $clock['slot'] ) ) {
				continue;
			}
			$first = (string) $waters[ $w ]['start'];
			if ( ! Replay::is_date( $first ) || strcmp( $first, $start ) < 0 || strcmp( $first, (string) $today ) > 0 || ! in_array( $w, self::waters_on( $clock['timeline'], $first ), true ) ) {
				continue;
			}
			$step  = self::copper_start_step( (array) $waters[ $w ]['steps'], '' );
			$tank  = $facts[ $w . '|' . self::COPPER_START . '|' . $first ] ?? null;
			if ( ( null !== $step && self::copper_in( $pools[ $w ][ $first ] ?? array(), (float) Dose::step_level( (string) $step['label'] ) ) ) || ( null !== $tank && in_array( $tank['verb'], array( 'hadcu', 'started' ), true ) ) ) {
				return null;
			}
		}
		$day   = '';
		$there = array();
		for ( $date = $start; strcmp( $date, (string) $today ) <= 0; $date = Replay::add_days( $date, 1 ) ) {
			foreach ( self::waters_on( $clock['timeline'], $date ) as $w ) {
				if ( ! empty( $waters[ $w ]['quarantine'] ) ) {
					$there[] = $w;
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
		// Judged on the schedule of the water of that day — never of the water it stands in now: the one it ended
		// the day in when that one starts with copper, else the morning's that does. None does: it has started.
		$judge = '';
		$step  = null;
		foreach ( $there as $w ) {
			$cu = self::copper_start_step( (array) $waters[ $w ]['steps'], (string) $waters[ $w ]['area'] );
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
			return null;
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
					: self::dose_words( $name, $k, $needed, (int) $row['run'], $planned_on( $k - 1 ) ) ),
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
					$words = $behind || (int) $walk['run_no'] > 1 ? self::dose_words( $name, $n, $needed, (int) $walk['run_no'], $planned_on( $n - 1 ) ) : '';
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
	 * "Dose 4 of 5 today (planned 12-08-26)." / "Dose 2 of 5 of the new run today."
	 *
	 * @param string $name    Medication name.
	 * @param int    $n       Dose number.
	 * @param int    $needed  Doses in a run.
	 * @param int    $run_no  Which run.
	 * @param string $planned The plan's day of that dose ('' = none).
	 * @return string
	 */
	private static function dose_words( $name, $n, $needed, $run_no, $planned ) {
		unset( $name );
		if ( (int) $run_no > 1 || '' === (string) $planned ) {
			/* translators: 1: dose number, 2: doses in a run */
			return sprintf( __( 'Dose %1$d of %2$d of the new run.', 'fishotel-misc-plugin' ), (int) $n, (int) $needed );
		}
		/* translators: 1: dose number, 2: doses in a run, 3: date */
		return sprintf( __( 'Dose %1$d of %2$d (planned %3$s; the run moved after a late dose).', 'fishotel-misc-plugin' ), (int) $n, (int) $needed, \FisHotel\Misc\Dates::us( (string) $planned ) );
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
	 * @param array  $at      The water of the day it was due (null = the same water).
	 * @return array
	 */
	private static function step_item( array $water, $kind, $subject, $label, $date, $for, array $groups, $at = null ) {
		$where = (string) $water['label'];
		$at    = is_array( $at ) ? $at : $water;
		$other = (string) $at['key'] !== (string) $water['key'];
		if ( 'copper_test' === $kind ) {
			$text = $other
				/* translators: 1: water now, 2: date, 3: the water of that day */
				? sprintf( __( '%1$s · No copper reading in %3$s on %2$s.', 'fishotel-misc-plugin' ), $where, \FisHotel\Misc\Dates::us( $date ), (string) $at['label'] )
				/* translators: 1: water, 2: date */
				: sprintf( __( '%1$s · No copper reading on %2$s.', 'fishotel-misc-plugin' ), $where, \FisHotel\Misc\Dates::us( $date ) );
		} else {
			$text = $other
				/* translators: 1: water now, 2: step, 3: date, 4: the water of that day */
				? sprintf( __( '%1$s · %2$s in %4$s was due %3$s and is not logged.', 'fishotel-misc-plugin' ), $where, $label, \FisHotel\Misc\Dates::us( $date ), (string) $at['label'] )
				/* translators: 1: water, 2: step, 3: date */
				: sprintf( __( '%1$s · %2$s was due %3$s and is not logged.', 'fishotel-misc-plugin' ), $where, $label, \FisHotel\Misc\Dates::us( $date ) );
			if ( 'copper_step' === $kind ) {
				$text .= ' ' . __( 'Copper does not move the schedule: dose it back up.', 'fishotel-misc-plugin' );
			}
		}
		if ( '' !== $for ) {
			$text = rtrim( $text, '.' ) . ' — ' . sprintf( /* translators: %s: "day 4 group" */ __( 'for the %s', 'fishotel-misc-plugin' ), $for ) . '.';
		}
		return array(
			'id'      => $at['key'] . '|' . $subject . '|' . $date,
			'water'   => (string) $water['key'],
			'at'      => (string) $at['key'],
			'at_where' => (string) $at['label'],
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
	 * @param bool   $here    Whether the group stood in this water the day the dose was due.
	 * @param string[] $baths  The bath and move days now in force for its groups (a shift; [] = as planned).
	 * @param string   $there  The water the dose was due in, when another one ('' = this water).
	 * @return array
	 */
	private static function run_item( array $water, $med, array $rule, array $walk, $due, $subject = '', $here = true, array $baths = array(), $there = '' ) {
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
		$shown = array( (string) $due, \FisHotel\Misc\Dates::us( $due ) );
		// The day it was due, and the water when that was another one ("12-06-26 in Building 600").
		$on = '' !== (string) $there ? sprintf( /* translators: 1: date, 2: water */ __( '%1$s in %2$s', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $due ), (string) $there ) : \FisHotel\Misc\Dates::us( $due );
		// The medication, and the water when the run is another water's ("Metronidazole in Building 500").
		$named = '' !== (string) $there ? sprintf( /* translators: 1: medication, 2: water */ __( '%1$s in %2$s', 'fishotel-misc-plugin' ), $label, (string) $there ) : $label;
		if ( 'last_day' === $walk['state'] ) {
			// The doses after it move one day later only when there are doses after it.
			$moves = (int) $walk['n'] < $needed ? ' ' . __( 'Today is the last day this run holds; the doses after it move one day later.', 'fishotel-misc-plugin' ) : ' ' . __( 'Today is the last day this run holds.', 'fishotel-misc-plugin' );
			/* translators: 1: water, 2: medication, 3: dose number, 4: doses in a run, 5: date */
			$text = sprintf( __( '%1$s · %2$s dose %3$d of %4$d was due %5$s and is not logged.', 'fishotel-misc-plugin' ), $where, $label, (int) $walk['n'], $needed, $on ) . $moves;
		} elseif ( '' === (string) $walk['last'] && ! $here && '' === (string) $there ) {
			// Its first dose was due while it stood in other water: said from today's facts, here.
			/* translators: 1: water, 2: medication, 3: doses after the first, 4: "every other day" */
			$text  = sprintf( __( '%1$s · %2$s: no dose is logged for this run; it was due before these fish came into this water. The next dose starts the run: it and %3$d more, %4$s.', 'fishotel-misc-plugin' ), $where, $label, $needed - 1, self::every_words( (int) $rule['gap'], (int) $rule['slack'] ) );
			$shown = array( '', '' );
		} elseif ( '' === (string) $walk['last'] ) {
			/* translators: 1: water, 2: medication, 3: doses in a run, 4: date, 5: doses after the first, 6: "every other day" */
			$text = sprintf( __( '%1$s · %2$s dose 1 of %3$d was due %4$s and is not logged. The next dose starts the run: it and %5$d more, %6$s.', 'fishotel-misc-plugin' ), $where, $label, $needed, $on, $needed - 1, self::every_words( (int) $rule['gap'], (int) $rule['slack'] ) );
		} elseif ( empty( $rule['late_red'] ) && self::last_assumed( $walk ) ) {
			// The dose before was only taken as given: the day it is due by, and no day of a dose that is not logged.
			$by    = Replay::add_days( (string) $walk['last'], (int) $rule['slack'] );
			/* translators: 1: water, 2: medication, 3: dose number, 4: last day it held, 5: gap, 6: slack */
			$text  = sprintf( __( '%1$s · %2$s: dose %3$d was due by %4$s; no dose is logged for this run. The next dose counts as a new first dose; another follows %5$d to %6$d days after it.', 'fishotel-misc-plugin' ), $where, $named, $in_run + 1, \FisHotel\Misc\Dates::us( $by ), (int) $rule['gap'], (int) $rule['slack'] );
			/* translators: %s: date */
			$shown = array( $by, sprintf( __( 'due by %s', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $by ) ) );
		} elseif ( empty( $rule['late_red'] ) ) {
			/* translators: 1: water, 2: medication, 3: dose number, 4: last day it held, 5: days, 6: last dose, 7: gap, 8: slack */
			$text  = sprintf( __( '%1$s · %2$s: dose %3$d was due by %4$s (%5$d days after %6$s). The next dose counts as a new first dose; another follows %7$d to %8$d days after it.', 'fishotel-misc-plugin' ), $where, $named, $in_run + 1, \FisHotel\Misc\Dates::us( Replay::add_days( (string) $walk['last'], (int) $rule['slack'] ) ), (int) $rule['slack'], \FisHotel\Misc\Dates::us( (string) $walk['last'] ), (int) $rule['gap'], (int) $rule['slack'] );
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
	 * @param string  $qt     Their QT start, when the day judged is a later one (the first day in quarantine water).
	 * @param array   $judge  The water it is judged in (null = this one).
	 * @param string  $member The first of its groups (the line's id).
	 * @param bool    $tank   The line of a temporary tank's own clock (null = when the water is one).
	 * @return array
	 */
	private static function held_item( array $water, $start, array $stays, array $ids, array $copper, $today, $qt = '', $judge = null, $member = '', $tank = null ) {
		$tank  = null === $tank ? 'temp' === $water['type'] : (bool) $tank;
		$label = (string) $water['label'];
		$judge = is_array( $judge ) ? $judge : $water;
		$where = $label;
		// The day judged, and the water it stood in that day when that is another one ("12-01-26 in Building 600").
		$on = (string) $judge['key'] !== (string) $water['key']
			/* translators: 1: date, 2: water */
			? sprintf( __( '%1$s in %2$s', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $start ), (string) $judge['label'] )
			: \FisHotel\Misc\Dates::us( $start );
		$days  = (int) $copper['days'];
		if ( ! $tank && Replay::is_date( $qt ) && $qt !== (string) $start ) {
			$groups = self::groups_text( $stays );
			$text   = $days > 1
				/* translators: 1: water, 2: groups, 3: date, 4: days, 5: date */
				? sprintf( __( '%1$s · QT has not started for %2$s: no copper since %3$s, the first day they were in quarantine water (%4$d days; QT start %5$s). Nothing else is due for them until it starts.', 'fishotel-misc-plugin' ), $where, $groups, $on, $days, \FisHotel\Misc\Dates::us( $qt ) )
				/* translators: 1: water, 2: groups, 3: date, 4: date */
				: sprintf( __( '%1$s · QT has not started for %2$s: no copper was logged on %3$s, the first day they were in quarantine water (QT start %4$s). Nothing else is due for them until it starts.', 'fishotel-misc-plugin' ), $where, $groups, $on, \FisHotel\Misc\Dates::us( $qt ) );
		} elseif ( $tank ) {
			$text = $days > 1
				/* translators: 1: tank, 2: date, 3: days */
				? sprintf( __( '%1$s · QT has not started: no copper since %2$s, the tank\'s first treatment day (%3$d days). Nothing else is due until it starts.', 'fishotel-misc-plugin' ), $where, $on, $days )
				/* translators: 1: tank, 2: date */
				: sprintf( __( '%1$s · QT has not started: no copper was logged on %2$s, the tank\'s first treatment day. Nothing else is due until it starts.', 'fishotel-misc-plugin' ), $where, $on );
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
		return substr( sha1( (string) ( $item['id'] ?? '' ) . '|' . (string) ( $item['text'] ?? '' ) ), 0, 12 );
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
	 * with the hidden marker; a QT start moves through Qt_Start::set() (a
	 * temporary tank: its first treatment day, Temp_Tanks::edit()).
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
					return false === $id ? array( 'error' => __( 'It could not be saved.', 'fishotel-misc-plugin' ) ) : array(
						'message' => __( 'Taken back. It is open again.', 'fishotel-misc-plugin' ),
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
	 * Qt_Start's own words); a temporary tank moves its first treatment day
	 * (Temp_Tanks::edit()), not the fish's own QT start.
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
		// A temporary tank's own line (its clock: the member is the tank); a group held before it came into a tank
		// has a line of its own, answered as any group's.
		$tank = 0 === strpos( $here, 's' ) && in_array( $here, $members, true );
		// The water of that day: where its groups stood (the tank itself, on its own clock).
		if ( $tank ) {
			$water = $here;
		} elseif ( in_array( $verb, array( 'hadcu', 'logcu' ), true ) ) {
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
		$for = array_fill_keys( $members, $day );
		if ( $tank ) {
			// The tank's answer is the record for each fish in it too, at the fish's own QT start (that start does
			// not change): moved out of the tank later, a group is not held again for it.
			foreach ( (array) $item['groups'] as $stay_id ) {
				$stay = $store->stay( (int) $stay_id, $today, $settings );
				if ( $stay && Replay::is_date( $stay['qt_start_date'] ?? null ) ) {
					$for[ (string) (int) $stay_id ] = (string) $stay['qt_start_date'];
				}
			}
		}
		$started = 'qt_later' === $verb ? '' : self::marker( 'hadcu' === $verb ? 'hadcu' : 'started', $water, self::COPPER_START, $day, self::members_extra( $for, $day ) );
		if ( $tank ) {
			$setup = null;
			foreach ( $read['tanks'] as $one ) {
				if ( Layout::is_slot( $one ) && ! empty( $one['setup']['id'] ) && 's' . (int) $one['setup']['id'] === $water ) {
					$setup = (array) $one['setup'];
				}
			}
			if ( null === $setup ) {
				return array( 'error' => __( 'That is no longer open — the list was redrawn.', 'fishotel-misc-plugin' ) );
			}
			$move = $day !== (string) ( $setup['start_date'] ?? '' );
			if ( $move && ! Temp_Tanks::start_in_range( $day, $today ) ) {
				/* translators: 1: earliest date, 2: latest date */
				return array( 'error' => sprintf( __( 'Pick a start date from %1$s to %2$s.', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( Replay::add_days( $today, -Temp_Tanks::START_BACK ) ), \FisHotel\Misc\Dates::us( Replay::add_days( $today, Temp_Tanks::START_AHEAD ) ) ) );
			}
			if ( ! $move && in_array( $verb, array( 'qt_on', 'qt_later' ), true ) ) {
				return array( 'error' => __( 'That is no longer open — the list was redrawn.', 'fishotel-misc-plugin' ) );
			}
			// Every check is made before anything is written: the first treatment day moves first (it can still
			// be refused by the store); the copper of that day and the answer are written only once it moved.
			if ( $move ) {
				$done = Temp_Tanks::edit( $store, $setup, array( 'start_date' => $day ), array( 'today' => $today ) );
				if ( empty( $done['ok'] ) ) {
					return array( 'error' => implode( ' ', (array) ( $done['errors'] ?? array() ) ) );
				}
			}
			$ids = array();
			if ( $need ) {
				$ids[] = self::late_dose( $store, $read['tanks'], $water, 'copper', (float) $amount, $unit, $day, $base, $today );
				if ( false === $ids[0] ) {
					/* translators: %s: date */
					return array( 'error' => sprintf( __( 'The tank\'s first treatment day is now %s, but its copper could not be logged. Log it on that day.', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $day ) ) );
				}
			}
			$message = $move
				/* translators: %s: date */
				? sprintf( __( 'The tank\'s first treatment day is now %s. The fish\'s own QT start did not change.', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $day ) )
				/* translators: %s: date */
				: sprintf( __( 'The tank\'s first treatment day stays %s.', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $day ) );
			if ( '' !== $started ) {
				$ids[] = self::write_note( $store, $read['tanks'], $water, self::start_sentence( $verb, $day, $item ) . $started, $base );
			}
			return array(
				'message' => $message . self::start_after( $store, $item, $verb, $day, $had || $need, $today, $settings, $protocols ),
				'log_ids' => array_values( array_filter( array_map( 'intval', $ids ) ) ),
			);
		}
		// Every group checked first: nothing is written when one of them cannot start that day.
		if ( ! Qt_Start::ready() ) {
			return array( 'error' => Qt_Start::updating_text() );
		}
		$move = false;
		foreach ( (array) $item['groups'] as $stay_id ) {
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
			$done = Qt_Start::set( $store, array_map( 'intval', (array) $item['groups'] ), $day, $base, $today, $settings, true );
			if ( '' !== (string) $done['error'] ) {
				return array( 'error' => (string) $done['error'] );
			}
		}
		if ( $need ) {
			$ids[] = self::late_dose( $store, $read['tanks'], $water, 'copper', (float) $amount, $unit, $day, $base, $today );
		}
		if ( '' !== $started ) {
			$ids[] = self::write_note( $store, $read['tanks'], $here, self::start_sentence( $verb, $day, $item ) . $started, $base );
		}
		$stays = array();
		foreach ( (array) $item['groups'] as $stay_id ) {
			$stay = $store->stay( (int) $stay_id, $today, $settings );
			if ( $stay ) {
				$stays[] = $stay;
			}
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
		return array(
			'message'   => $message . self::start_after( $store, $item, $verb, $day, $had || $need, $today, $settings, $protocols ),
			'log_ids'   => array_values( array_filter( array_map( 'intval', $ids ) ) ),
			'event_ids' => (array) $done['event_ids'],
		);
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
