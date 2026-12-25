<?php
/**
 * Clean Room to-do — PURE: everything due today as ONE list, by water
 * system. "There isn't really single tanks except the hospital tanks.
 * Everything else are systems when it comes to medication and such, as
 * they are all connected."
 *
 * One block per building with fish — the whole shared system: its name,
 * its gallons, its schedule and the day(s) its groups are on — and one
 * block per temporary tank that is set up (its own water, its own
 * schedule, its own clock). The quarantine systems come first, then the
 * temporary tanks, then any Clean Room building with something due.
 *
 * In a building's block every due dose, test and water change appears
 * ONCE FOR THE SYSTEM, never once per tank: it is worked out from the
 * groups in the building with the same rules as a tank's own to-do
 * (Protocol::todo() — a step is due on a day number, in an area), one run
 * per distinct day. When the groups are on different days and that makes
 * different steps due, each step is listed once and says which day's
 * group it is for. Only what really is per tank — the feeding — is per
 * tank, collapsed to one line ("Feed — 7 tanks with fish").
 *
 * One truth, wherever it is ticked. A system step is done when the day's
 * log of the building — the entries on the building itself and on any of
 * its tanks: one water, one pool — holds
 *   - a tick of that step: on the system (note = the step's key) or on a
 *     tank's own screen (note = "<key> #<stay>"), or
 *   - for the copper test, a copper reading taken on any tank, or
 *   - for a dose step, a dose naming the same medication — a step that
 *     names several ("A + B + C") needs a dose of each, or a tick by
 *     hand (settle_combos()).
 * overlay() then marks the same step done on every tank of the building,
 * so the Board and each tank's phone screen say what this list says.
 *
 * The medication and the dose a line shows come from the step's own
 * label ("Chloroquine 40 mg/gal" names both); a step that names a
 * medication but no rate gets the Dose sheet's own suggestion for the
 * system's gallons, worded as a suggestion.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room;

defined( 'ABSPATH' ) || exit;

/**
 * Class Todo
 */
class Todo {

	/**
	 * The kinds a tick may carry: a step's own kind. Never 'copper' (a
	 * reading has a value) and never 'note'.
	 *
	 * @var string[]
	 */
	const TICK_KINDS = array( 'feed', 'dose', 'test', 'water_change', 'other' );

	/**
	 * The filter the count is offered through —
	 * apply_filters( 'fishotel_cleanroom_todo', null ) answers summary(),
	 * or stays null while this section is off — and the Today section's
	 * filter this section adds its one line to (today_line()).
	 *
	 * @var string
	 */
	const SUMMARY_FILTER = 'fishotel_cleanroom_todo';

	/**
	 * The id of the To do tab's Pull today block: the Today page's button
	 * opens the list itself, not the top of the page.
	 */
	const PULL_ANCHOR = 'fh-pull-today';
	const TODAY_FILTER   = 'fishotel_today_lines';

	/**
	 * The key of this section's line among the Today section's lines.
	 *
	 * @var string
	 */
	const TODAY_LINE_KEY = 'clean-room-todo';

	/* ============================================================== */
	/*  Medications and doses a step names                             */
	/* ============================================================== */

	/**
	 * The medication a step label or a log note names (Protocol's list,
	 * by alias), or null. Wrapped: whatever happens to that list, the
	 * to-do still renders.
	 *
	 * @param string $text Label or note.
	 * @return string|null Medication key.
	 */
	public static function medication_key( $text ) {
		try {
			$key = Protocol::medication_key( (string) $text );
		} catch ( \Throwable $e ) {
			return null;
		}
		return is_string( $key ) && '' !== $key ? $key : null;
	}

	/**
	 * The display name of the medication a label names ('' when none).
	 *
	 * @param string $text Step label.
	 * @return string
	 */
	public static function medication_name( $text ) {
		$key = self::medication_key( $text );
		if ( null === $key ) {
			return '';
		}
		try {
			return (string) Protocol::medication_label( $key );
		} catch ( \Throwable $e ) {
			return '';
		}
	}

	/**
	 * The dose a step names, for a water volume: a rate in its label
	 * ("40 mg/gal" → "40 mg/gal = 8.2 g for 205 gal"), else the Dose
	 * sheet's own suggestion for the medication it names ("suggested
	 * 5.1 g for 205 gal"), else ''. The rate, the amount and its unit are
	 * Dose::step_dose()'s — the sum the Dose sheet runs for the same step
	 * in the same water — so this line and the sheet say the same thing:
	 * never a number the step and the sheet do not already give.
	 *
	 * @param string $label   Step label.
	 * @param int    $gallons The water it goes into (0 = not known).
	 * @return string
	 */
	public static function dose_text( $label, $gallons ) {
		$gallons = (int) $gallons;

		try {
			$step = Dose::step_dose( (string) $label, $gallons, Medications::current() );
		} catch ( \Throwable $e ) {
			return '';
		}
		if ( null === $step['rate'] ) {
			return '';
		}

		$rate = $step['named'] ? Dose::rate_short( $step['rate'], $step['unit'], $step['per'] ) : '';
		if ( $gallons <= 0 || ! is_array( $step['plan'] ) || 'ok' !== (string) $step['plan']['state'] ) {
			return $rate; // No water to work it out for: the rate the step names, or nothing.
		}

		$amount = Dose::amount_text( (float) $step['plan']['amount'], (string) $step['plan']['unit'] );
		return ( '' !== $rate ? $rate . ' = ' : 'suggested ' ) . $amount . ' for ' . $gallons . ' gal';
	}

	/**
	 * What a line says beside its step: the medication it names (when the
	 * label is not already just that name) and the dose.
	 *
	 * @param string $label   Step label.
	 * @param string $kind    Step kind.
	 * @param int    $gallons Water volume.
	 * @return array{medication: string, dose: string}
	 */
	public static function names( $label, $kind, $gallons ) {
		if ( 'dose' !== (string) $kind ) {
			return array(
				'medication' => '',
				'dose'       => '',
			);
		}
		$parts = self::combo( $label );
		if ( $parts ) {
			// Several medications in one step: the label already names them;
			// a suggestion says whose it is.
			$doses = array();
			foreach ( $parts as $part ) {
				$dose = self::dose_text( $part, $gallons );
				if ( '' !== $dose ) {
					$name    = self::medication_name( $part );
					$doses[] = ( '' !== $name ? $name : $part ) . ': ' . $dose;
				}
			}
			return array(
				'medication' => '',
				'dose'       => implode( '; ', $doses ),
			);
		}
		$name = self::medication_name( $label );
		return array(
			'medication' => '' !== $name && strtolower( $name ) !== strtolower( trim( (string) $label ) ) ? $name : '',
			'dose'       => self::dose_text( $label, $gallons ),
		);
	}

	/* ============================================================== */
	/*  A step that names several medications                          */
	/* ============================================================== */

	/**
	 * The medications a dose step names when it names several — one part
	 * per "+" ("Metronidazole + Kanamycin + Furan-2"). Empty for a label
	 * without a "+", or with an empty part: that is no combo.
	 *
	 * @param string $label Step label.
	 * @return string[]
	 */
	public static function combo( $label ) {
		$label = (string) $label;
		if ( false === strpos( $label, '+' ) ) {
			return array();
		}
		$parts = array_map( 'trim', explode( '+', $label ) );
		if ( count( $parts ) < 2 || in_array( '', $parts, true ) ) {
			return array();
		}
		return $parts;
	}

	/**
	 * Whether one part of a combo was dosed today: a dose entry naming
	 * the same medication — by the medication list when the part is on
	 * it, else by its name as typed, as a whole word.
	 *
	 * @param string  $part One part of combo().
	 * @param array[] $rows The day's entries (kind, note).
	 * @return bool
	 */
	public static function part_dosed( $part, array $rows ) {
		$part = strtolower( trim( (string) $part ) );
		if ( '' === $part ) {
			return false;
		}
		$key = self::medication_key( $part );
		foreach ( $rows as $row ) {
			if ( 'dose' !== (string) ( $row['kind'] ?? '' ) ) {
				continue;
			}
			$note = strtolower( (string) ( $row['note'] ?? '' ) );
			if ( null !== $key ) {
				if ( $key === self::medication_key( $note ) ) {
					return true;
				}
			} elseif ( 1 === preg_match( '/(?<![a-z0-9])' . preg_quote( $part, '/' ) . '(?![a-z0-9])/', $note ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * A dose step that names several medications is not done by a dose of
	 * one of them. Protocol::todo() ticks a dose step when the medication
	 * its label names FIRST was dosed; for a combo that is one of three.
	 * Here such a step counts as done only when it was ticked by hand
	 * (its own key among the notes) or EVERY part has a dose today —
	 * anything else is left open for a tick. Steps naming one medication,
	 * and every other kind, pass through as they are.
	 *
	 * @param array[] $items Protocol::todo() items (key, label, kind, done).
	 * @param array[] $rows  The day's entries the items were worked out from.
	 * @return array[]
	 */
	public static function settle_combos( array $items, array $rows ) {
		foreach ( $items as $index => $item ) {
			if ( empty( $item['done'] ) || 'dose' !== (string) ( $item['kind'] ?? '' ) ) {
				continue;
			}
			$parts = self::combo( (string) ( $item['label'] ?? '' ) );
			if ( ! $parts ) {
				continue;
			}
			$by_hand = false;
			foreach ( $rows as $row ) {
				if ( Protocol::tick_key( (string) ( $row['note'] ?? '' ) ) === (string) $item['key'] ) {
					$by_hand = true;
					break;
				}
			}
			if ( $by_hand ) {
				continue;
			}
			foreach ( $parts as $part ) {
				if ( ! self::part_dosed( $part, $rows ) ) {
					$items[ $index ]['done'] = false;
					break;
				}
			}
		}
		return $items;
	}

	/* ============================================================== */
	/*  Keys and ticks                                                 */
	/* ============================================================== */

	/**
	 * A tick's note as a label again: "furan-2 #0" → "furan-2".
	 *
	 * @param string $key The note.
	 * @return string
	 */
	public static function key_label( $key ) {
		return trim( (string) preg_replace( '/\s+#\d+$/', '', (string) $key ) );
	}

	/**
	 * Whether the day's entries hold a tick of a step: its system key, or
	 * the key of one group on one tank ("<key> #<stay>").
	 *
	 * @param string  $key  Protocol::tick_key() of the step's label.
	 * @param array[] $rows Log rows (note).
	 * @return bool
	 */
	public static function ticked( $key, array $rows ) {
		$key = (string) $key;
		if ( '' === $key ) {
			return false;
		}
		foreach ( $rows as $row ) {
			$note = Protocol::tick_key( (string) ( $row['note'] ?? '' ) );
			if ( $note === $key || ( 0 === strpos( $note, $key . ' #' ) && ctype_digit( substr( $note, strlen( $key ) + 2 ) ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The day's pool of a shared system: every entry on the building
	 * itself and on any of its tanks — it is one water.
	 *
	 * @param array[] $rows        The day's log rows (tank_id, building_id, …).
	 * @param int     $building_id Building id.
	 * @param int[]   $tank_ids    Its tanks.
	 * @return array[]
	 */
	public static function pool( array $rows, $building_id, array $tank_ids ) {
		$tank_ids = array_map( 'intval', $tank_ids );
		$out      = array();
		foreach ( $rows as $row ) {
			$tank = (int) ( $row['tank_id'] ?? 0 );
			if ( $tank > 0 ? in_array( $tank, $tank_ids, true ) : (int) ( $row['building_id'] ?? 0 ) === (int) $building_id ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	/**
	 * The day's entries of one setup: on its tank, written while it stood
	 * there. What an earlier setup in the same slot logged is not this
	 * one's.
	 *
	 * @param array[] $rows     The day's log rows (tank_id, setup_id, …).
	 * @param int     $tank_id  The slot's tank.
	 * @param int     $setup_id The setup.
	 * @return array[]
	 */
	public static function setup_rows( array $rows, $tank_id, $setup_id ) {
		$out = array();
		foreach ( $rows as $row ) {
			if ( (int) ( $row['tank_id'] ?? 0 ) === (int) $tank_id && (int) $setup_id > 0 && (int) ( $row['setup_id'] ?? 0 ) === (int) $setup_id ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	/* ============================================================== */
	/*  A tank's own to-do                                             */
	/* ============================================================== */

	/**
	 * A rack tank's own to-do (Protocol::todo() + the combos), each group
	 * on the steps it runs today (0.46.39): $by_stay gives a group's own
	 * steps (Missed::room() 'todo_steps' — a medication run on its real
	 * days, a held group fed only); a group not in it runs $steps. With no
	 * group of the tank in $by_stay this is exactly Protocol::todo() over
	 * the tank, as before. The order is Protocol::todo()'s: the feeding
	 * first, then each group in turn.
	 *
	 * @param array[]    $steps     The building's schedule.
	 * @param array[]    $occupants The tank's groups.
	 * @param string     $today     Site date.
	 * @param string     $area      The tank's area.
	 * @param array[]    $rows      Its rows of today.
	 * @param array|null $by_stay   Stay id => steps (null = none).
	 * @return array[]
	 */
	public static function tank_todo( array $steps, array $occupants, $today, $area, array $rows, $by_stay = null ) {
		$own = false;
		if ( is_array( $by_stay ) && $by_stay ) {
			foreach ( $occupants as $stay ) {
				if ( isset( $by_stay[ (int) ( $stay['id'] ?? 0 ) ] ) ) {
					$own = true;
					break;
				}
			}
		}
		if ( ! $own ) {
			return $steps ? self::settle_combos( Protocol::todo( $steps, $occupants, $today, (string) $area, $rows ), $rows ) : array();
		}
		$out = array();
		foreach ( Protocol::todo( $steps, $occupants, $today, (string) $area, $rows ) as $item ) {
			if ( 'feed' === (string) $item['kind'] ) {
				$out[] = $item;
			}
		}
		foreach ( $occupants as $stay ) {
			$mine = $by_stay[ (int) ( $stay['id'] ?? 0 ) ] ?? $steps;
			foreach ( Protocol::todo( $mine, array( $stay ), $today, (string) $area, $rows ) as $item ) {
				if ( 'feed' !== (string) $item['kind'] ) {
					$out[] = $item;
				}
			}
		}
		return self::settle_combos( $out, $rows );
	}

	/**
	 * The to-do of a temporary tank today, in the shape Protocol::todo()
	 * gives a rack tank: from the setup's OWN steps, on the setup's OWN
	 * clock (day 1 = its treatment start date), ticked by its own
	 * entries. The feeding is listed only while fish are in it; the
	 * treatment runs whether or not they have been moved in yet. A step's
	 * "where" does not apply: the tank is its own place.
	 *
	 * @param array   $setup     The open setup (steps, start_date).
	 * @param array[] $occupants The tank's open stays.
	 * @param string  $today     Site date.
	 * @param array[] $rows      This setup's entries of today (setup_rows()).
	 * @param array|null $steps  The steps it runs today (Missed::room() 'water_steps'); null = the setup's.
	 * @return array[] key, label, kind, note, stay_id (0), species (''), day, done.
	 */
	public static function temp_todo( array $setup, array $occupants, $today, array $rows, $steps = null ) {
		$day   = Temp_Tanks::day( $setup, $today );
		// The steps as the tank runs them today (0.46.39, Missed::room()), else the setup's own.
		$steps = is_array( $steps ) ? $steps : ( isset( $setup['steps'] ) && is_array( $setup['steps'] ) ? $setup['steps'] : array() );
		if ( null === $day || ! $steps ) {
			return array();
		}

		$fish = false;
		foreach ( $occupants as $stay ) {
			if ( (int) ( $stay['qty_live'] ?? 0 ) > 0 ) {
				$fish = true;
				break;
			}
		}

		// One stand-in "group" on the tank's own day: the same due rules
		// and the same ticking (a reading, a dose, a tick) as everywhere.
		$clock = array(
			array(
				'id'       => 0,
				'species'  => '',
				'qty_live' => 1,
				'day'      => $day,
			),
		);

		$out = array();
		foreach ( self::settle_combos( Protocol::todo( $steps, $clock, $today, '', $rows ), $rows ) as $item ) {
			if ( 'feed' === (string) $item['kind'] && ! $fish ) {
				continue;
			}
			$out[] = $item;
		}
		return $out;
	}

	/* ============================================================== */
	/*  The list                                                       */
	/* ============================================================== */

	/**
	 * "day 3" / "days 3 and 9" / "days 2, 5 and 9".
	 *
	 * @param int[]  $days   Day numbers.
	 * @param string $suffix Appended after each number ('' or ' group').
	 * @return string
	 */
	public static function days_text( array $days, $suffix = '' ) {
		$days = array_values( array_unique( array_map( 'intval', $days ) ) );
		sort( $days );
		if ( ! $days ) {
			return '';
		}
		if ( '' !== $suffix ) {
			$parts = array();
			foreach ( $days as $day ) {
				$parts[] = 'day ' . $day;
			}
			$last = array_pop( $parts );
			return ( $parts ? implode( ', ', $parts ) . ' and ' : '' ) . $last . ( $parts ? ' groups' : ' group' );
		}
		if ( 1 === count( $days ) ) {
			return 'day ' . $days[0];
		}
		$last = array_pop( $days );
		return 'days ' . implode( ', ', $days ) . ' and ' . $last;
	}

	/**
	 * The system's due steps — every dose, test, water change and other
	 * step ONCE, however many tanks have fish: one run of the tank rules
	 * per distinct day, merged by step.
	 *
	 * @param array[] $steps       The building's template.
	 * @param int[]   $days        The distinct days its groups are on.
	 * @param string  $area        The building's area.
	 * @param array[] $pool        The day's pool of the building (pool()).
	 * @param string  $today       Site date.
	 * @param int     $gallons     System gallons.
	 * @param int     $building_id Building id.
	 * @param array[]|null $clocks [ { day, steps } ] — each group day with the steps it runs today
	 *                             (0.46.39, Missed::room()); null = every day on $steps.
	 * @return array[] Items (scope 'system'), template order.
	 */
	public static function system_items( array $steps, array $days, $area, array $pool, $today, $gallons, $building_id, $clocks = null ) {
		$days = array_values( array_unique( array_map( 'intval', $days ) ) );
		sort( $days );
		if ( ! $days ) {
			return array();
		}

		$groups = array();
		foreach ( $days as $day ) {
			$groups[] = array(
				'id'       => 0,
				'species'  => '',
				'qty_live' => 1,
				'day'      => $day,
			);
		}

		if ( is_array( $clocks ) ) {
			// Each day with the steps its groups run today (0.46.39): one run of the rules per clock, day by
			// day — the same order as one run over every day when the steps are the same.
			usort(
				$clocks,
				static function ( $a, $b ) {
					return (int) $a['day'] - (int) $b['day'];
				}
			);
			$raws = array();
			foreach ( $clocks as $clock ) {
				$one = array(
					array(
						'id'       => 0,
						'species'  => '',
						'qty_live' => 1,
						'day'      => (int) $clock['day'],
					),
				);
				foreach ( Protocol::todo( (array) $clock['steps'], $one, $today, (string) $area, $pool ) as $raw ) {
					$raws[] = $raw;
				}
			}
		} else {
			$raws = Protocol::todo( $steps, $groups, $today, (string) $area, $pool );
		}

		$items = array();
		foreach ( self::settle_combos( $raws, $pool ) as $raw ) {
			if ( 'feed' === (string) $raw['kind'] ) {
				continue;
			}
			$label = (string) $raw['label'];
			$key   = Protocol::tick_key( $label );
			if ( ! isset( $items[ $key ] ) ) {
				$names         = self::names( $label, (string) $raw['kind'], $gallons );
				$items[ $key ] = array(
					'key'         => $key,
					'label'       => $label,
					'kind'        => (string) $raw['kind'],
					'note'        => (string) ( $raw['note'] ?? '' ),
					'medication'  => $names['medication'],
					'dose'        => $names['dose'],
					'days'        => array(),
					'for'         => '',
					'done'        => false,
					'scope'       => 'system',
					'building_id' => (int) $building_id,
					'tank'        => 0,
				);
			}
			$items[ $key ]['days'][] = (int) $raw['day'];
			if ( ! empty( $raw['done'] ) ) {
				$items[ $key ]['done'] = true;
			}
		}

		foreach ( $items as $key => $item ) {
			$item['days'] = array_values( array_unique( $item['days'] ) );
			sort( $item['days'] );
			if ( ! $item['done'] && self::ticked( (string) $key, $pool ) ) {
				$item['done'] = true;
			}
			// Which day's group it is for — said only when the groups are
			// on different days and the step is not due for all of them.
			if ( count( $days ) > 1 && $item['days'] !== $days ) {
				$item['for'] = self::days_text( $item['days'], ' group' );
			}
			$items[ $key ] = $item;
		}

		return array_values( $items );
	}

	/**
	 * The feeding of a building, one line per feeding step: the tanks with
	 * fish, each fed or not (its own tick, or the building's), ticked all
	 * at once on the system or tank by tank.
	 *
	 * @param array[] $tanks       The building's tanks with their own to-do ('todo', 'number', 'id').
	 * @param int     $building_id Building id.
	 * @return array[] Items (scope 'feed').
	 */
	public static function feed_lines( array $tanks, $building_id ) {
		$lines = array();
		foreach ( $tanks as $tank ) {
			foreach ( (array) ( $tank['todo'] ?? array() ) as $item ) {
				if ( 'feed' !== (string) ( $item['kind'] ?? '' ) ) {
					continue;
				}
				$key = (string) $item['key'];
				if ( ! isset( $lines[ $key ] ) ) {
					$lines[ $key ] = array(
						'key'         => $key,
						'label'       => (string) $item['label'],
						'kind'        => 'feed',
						'note'        => (string) ( $item['note'] ?? '' ),
						'medication'  => '',
						'dose'        => '',
						'days'        => array(),
						'for'         => '',
						'done'        => true,
						'scope'       => 'feed',
						'building_id' => (int) $building_id,
						'tank'        => 0,
						'tanks'       => array(),
						'count'       => 0,
						'left'        => 0,
					);
				}
				$done                      = ! empty( $item['done'] );
				$lines[ $key ]['tanks'][]  = array(
					'tank_id' => (int) $tank['id'],
					'number'  => (int) $tank['number'],
					'done'    => $done,
				);
				$lines[ $key ]['count']++;
				if ( ! $done ) {
					$lines[ $key ]['left']++;
					$lines[ $key ]['done'] = false;
				}
			}
		}
		return array_values( $lines );
	}

	/**
	 * The newest copper reading among a system's tanks, the tank it was
	 * taken on (0 = on the building itself) and how it stands against the
	 * floor.
	 *
	 * @param array[] $tanks Tanks ('copper' => { value, logged_at, tank_id } | null, 'id', 'number').
	 * @param float   $floor The copper floor.
	 * @return array{value: float|null, logged_at: string, tank: int, state: string}
	 */
	public static function system_copper( array $tanks, $floor ) {
		$best    = null;
		$numbers = array();
		foreach ( $tanks as $tank ) {
			$numbers[ (int) ( $tank['id'] ?? 0 ) ] = (int) ( $tank['number'] ?? 0 );
			$reading                                = isset( $tank['copper'] ) && is_array( $tank['copper'] ) ? $tank['copper'] : null;
			if ( $reading && ( null === $best || strcmp( (string) $reading['logged_at'], (string) $best['logged_at'] ) > 0 ) ) {
				$best = array(
					'value'     => (float) $reading['value'],
					'logged_at' => (string) $reading['logged_at'],
					'tank'      => array_key_exists( 'tank_id', $reading ) ? (int) $reading['tank_id'] : (int) ( $tank['id'] ?? 0 ),
				);
			}
		}
		if ( null !== $best ) {
			$best['tank'] = isset( $numbers[ $best['tank'] ] ) ? $numbers[ $best['tank'] ] : 0;
		}
		if ( null === $best ) {
			return array(
				'value'     => null,
				'logged_at' => '',
				'tank'      => 0,
				'state'     => 'none',
			);
		}
		$best['state'] = Protocol::copper_state( $best['value'], (float) $floor );
		return $best;
	}

	/**
	 * A low reading that a copper dose has followed: the water was dosed
	 * at or after the reading, so it is not "below the floor" any more as far as
	 * anyone knows — it reads 'dosed' (test again) until the next reading.
	 * Any other copper is returned as it is.
	 *
	 * @param array   $copper system_copper().
	 * @param array[] $rows   The water's log rows (kind, note, logged_at UTC).
	 * @return array The same, with state 'dosed' when a copper dose came after a low reading.
	 */
	public static function after_dose( array $copper, array $rows ) {
		if ( 'low' !== (string) ( $copper['state'] ?? '' ) || '' === (string) ( $copper['logged_at'] ?? '' ) ) {
			return $copper;
		}
		foreach ( $rows as $row ) {
			if ( 'dose' === (string) ( $row['kind'] ?? '' )
				&& strcmp( (string) ( $row['logged_at'] ?? '' ), (string) $copper['logged_at'] ) >= 0
				&& 1 === preg_match( '/copper|\bcu\b/i', (string) ( $row['note'] ?? '' ) ) ) {
				$copper['state'] = 'dosed';
				return $copper;
			}
		}
		return $copper;
	}

	/**
	 * The flag a block raises about its copper (null when there is none):
	 * 'low' — the last reading is under the floor, as the tank screen
	 * flags it — and / or 'due' — the copper test is due today and no
	 * reading has ticked it; 'overdue' only when an earlier test day went
	 * by and no reading was taken on it or since (copper_late(), 0.46.43):
	 * on a schedule with a test every 4 days the last reading is always 4
	 * days old on a test day, and nothing is late. Only a block whose list
	 * holds a copper test today can be flagged: a hospital tank on
	 * antibiotics, or a Clean Room building, is not "low" for having no
	 * copper.
	 *
	 * @param string $where   The block's name.
	 * @param array  $copper  system_copper().
	 * @param bool   $due     Whether a copper test is still open today.
	 * @param string $today   Site date.
	 * @param mixed  $tz      Site zone.
	 * @param bool   $matters Whether a copper test is on the block's list today, open or ticked.
	 * @param string $late    The last test day before today that is still open ('' = none; copper_late()).
	 * @return array|null where, low, due, overdue, value, logged_at, days_ago.
	 */
	public static function copper_flag( $where, array $copper, $due, $today, $tz = null, $matters = true, $late = '' ) {
		$low = $matters && 'low' === (string) $copper['state'];
		if ( ! $low && ! $due ) {
			return null;
		}
		$ago  = null;
		$date = '';
		if ( '' !== (string) $copper['logged_at'] ) {
			$date = (string) Replay::event_date( (string) $copper['logged_at'], $tz );
			$n    = Replay::day_number( $date, (string) $today );
			$ago  = null === $n ? null : max( 0, $n - 1 );
		}
		return array(
			'where'     => (string) $where,
			'low'       => $low,
			'due'       => (bool) $due,
			'overdue'   => $due && '' !== (string) $late && strcmp( $date, (string) $late ) < 0,
			'value'     => $copper['value'],
			'logged_at' => (string) $copper['logged_at'],
			'days_ago'  => $ago,
		);
	}

	/**
	 * The last copper test day before today of a block's water that may
	 * have gone by without a reading ('' = none). In a building whose
	 * missed steps are judged (Missed::room()) it is the last one on its
	 * list — ticked or answered ones are not on it, nor days before its
	 * fish counted. In any other water (a temporary tank, whose missed
	 * steps are never judged; fish not checked for missed steps) it is the
	 * last test day of the schedule before today.
	 *
	 * @param string     $water  The water's key: 'b' + building id, 's' + setup id.
	 * @param array|null $missed Missed::room().
	 * @param array[]    $clocks The day each group is on, with its steps (day, steps).
	 * @param string     $area   The block's area ('' = every step).
	 * @param string     $today  Site date.
	 * @return string Y-m-d or ''.
	 */
	private static function copper_late( $water, $missed, array $clocks, $area, $today ) {
		$late = '';
		if ( 's' !== substr( (string) $water, 0, 1 ) && is_array( $missed ) && isset( $missed['waters'][ $water ] ) ) {
			foreach ( (array) ( $missed['waters'][ $water ]['missed'] ?? array() ) as $item ) {
				if ( 'copper_test' === (string) ( $item['kind'] ?? '' ) && strcmp( (string) $item['due'], (string) $today ) < 0 && strcmp( (string) $item['due'], $late ) > 0 ) {
					$late = (string) $item['due'];
				}
			}
			return $late;
		}
		foreach ( $clocks as $clock ) {
			$now   = (int) $clock['day'];
			$tests = array_filter( Protocol::resolve( (array) $clock['steps'], Replay::add_days( (string) $today, 1 - $now ) ), array( Protocol::class, 'is_copper_test' ) );
			for ( $day = $now - 1; $tests && $day >= 1; $day-- ) {
				if ( Protocol::due( $tests, $day, (string) $area ) ) {
					$date = Replay::add_days( (string) $today, $day - $now );
					$late = strcmp( $date, $late ) > 0 ? $date : $late;
					break;
				}
			}
		}
		return $late;
	}

	/**
	 * Whether a list of items holds a copper test — still open, or
	 * (with $any) at all.
	 *
	 * @param array[] $items Items.
	 * @param bool    $any   Whether a ticked one counts too.
	 * @return bool
	 */
	private static function copper_due( array $items, $any = false ) {
		foreach ( $items as $item ) {
			if ( ( $any || empty( $item['done'] ) ) && Protocol::is_copper_test( $item ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * How many items are still open.
	 *
	 * @param array[] $items Items.
	 * @return int
	 */
	private static function left( array $items ) {
		$n = 0;
		foreach ( $items as $item ) {
			if ( empty( $item['done'] ) ) {
				$n++;
			}
		}
		return $n;
	}

	/**
	 * The block of one shared system, or null when it has no fish.
	 *
	 * @param array   $building  Building row.
	 * @param array[] $tanks     Its tanks (occupants, todo, copper).
	 * @param array   $protocols Settings::protocols().
	 * @param array[] $rows      The day's log rows.
	 * @param string  $today     Site date.
	 * @param array   $settings  Settings (copper_floor).
	 * @param array   $fast      Feeding::plan(): the waters that go without food today (empty = none).
	 * @param array|null $missed Missed::room() (0.46.39): each group on the steps it runs today, the held
	 *                           groups out of the day count; null = the schedule for every group.
	 * @param array[]    $early  The fish of this water not checked in yet whose QT runs (Early_Qt::stand_ins(), 0.46.42).
	 * @return array|null
	 */
	public static function system_block( array $building, array $tanks, array $protocols, array $rows, $today, array $settings, array $fast = array(), $missed = null, array $early = array() ) {
		$live   = array();
		$days   = array();
		$ids    = array();
		$fish   = 0;
		$held   = is_array( $missed ) ? array_flip( array_map( 'intval', (array) ( $missed['held'] ?? array() ) ) ) : array();
		$own    = is_array( $missed ) ? (array) ( $missed['todo_steps'] ?? array() ) : array();
		$steps  = Protocol::steps_for( $building, $protocols );
		$clocks = array();
		$mixed  = false;
		$held_stays = array();
		$day_stays  = array();
		foreach ( $tanks as $tank ) {
			$ids[]   = (int) $tank['id'];
			$has_any = false;
			foreach ( (array) ( $tank['occupants'] ?? array() ) as $stay ) {
				if ( (int) ( $stay['qty_live'] ?? 0 ) <= 0 ) {
					continue;
				}
				$has_any = true;
				$fish   += (int) $stay['qty_live'];
				// A group waiting for its QT start (0.46.36) has no treatment day yet: never "day 0".
				// A group whose QT has not started (no copper on its first day, 0.46.39) adds no day either.
				if ( isset( $held[ (int) ( $stay['id'] ?? 0 ) ] ) ) {
					$stay['tank_number'] = (int) ( $tank['number'] ?? 0 );
					$held_stays[]        = $stay;
					continue;
				}
				if ( isset( $stay['day'] ) && null !== $stay['day'] && empty( $stay['qt_waiting'] ) ) {
					$stay['tank_number'] = (int) ( $tank['number'] ?? 0 );
					$day_stays[]         = $stay;
					$days[]              = (int) $stay['day'];
					$mine                = $own[ (int) ( $stay['id'] ?? 0 ) ] ?? $steps;
					if ( isset( $own[ (int) ( $stay['id'] ?? 0 ) ] ) ) {
						$mixed = true;
					}
					$clocks[ (int) $stay['day'] . '|' . md5( serialize( $mine ) ) ] = array(
						'day'   => (int) $stay['day'],
						'steps' => $mine,
					);
				}
			}
			if ( $has_any ) {
				$live[] = $tank;
			}
		}
		// Fish not checked in yet whose QT runs: their days and their steps, as a group's (0.46.42) — no fish and no tank counted.
		foreach ( $early as $one ) {
			if ( isset( $held[ (int) $one['id'] ] ) || null === $one['day'] || ! empty( $one['qt_waiting'] ) ) {
				continue;
			}
			$day_stays[] = $one;
			$days[]      = (int) $one['day'];
			$mine        = $own[ (int) $one['id'] ] ?? $steps;
			$mixed       = $mixed || isset( $own[ (int) $one['id'] ] );
			$clocks[ (int) $one['day'] . '|' . md5( serialize( $mine ) ) ] = array(
				'day'   => (int) $one['day'],
				'steps' => $mine,
			);
		}
		if ( ! $live && ! $early ) {
			return null;
		}
		$days = array_values( array_unique( $days ) );
		sort( $days );

		$area    = (string) ( $building['area'] ?? '' );
		$gallons = Layout::system_gallons( $building, $tanks );
		$pool    = self::pool( $rows, (int) $building['id'], $ids );
		$items   = array_merge(
			self::system_items( $steps, $days, $area, $pool, $today, $gallons, (int) $building['id'], $mixed ? array_values( $clocks ) : null ),
			$early ? self::early_feed( $live, $tanks, $early, $steps, $area, $rows, $today, (int) $building['id'] ) : self::feed_lines( $live, (int) $building['id'] )
		);
		$label   = Layout::building_label( $building );
		$copper  = self::after_dose( self::system_copper( $tanks, (float) ( $settings['copper_floor'] ?? 0 ) ), $pool );
		$waiting = self::waiting_note( $live, $today );
		$day_txt = self::days_text( $days );
		if ( '' === $day_txt && null !== $waiting && '' !== $waiting['header'] ) {
			$day_txt = $waiting['header']; // Only waiting fish: "waiting — QT starts 12-14-26".
		}
		$lines = self::early_note( $early, $missed );
		$first = null !== $waiting && $waiting['days'] ? (string) $waiting['days'][0] : '';
		foreach ( $days ? array() : $early as $one ) {
			if ( ! empty( $one['qt_waiting'] ) && ( '' === $first || strcmp( (string) $one['qt_start_date'], $first ) < 0 ) ) {
				$first = (string) $one['qt_start_date'];
				/* translators: %s: date */
				$day_txt = __( 'waiting', 'fishotel-misc-plugin' ) . ' — ' . sprintf( __( 'QT starts %s', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $first ) );
			}
		}

		return array(
			'type'        => 'system',
			'building_id' => (int) $building['id'],
			'number'      => (int) $building['number'],
			'area'        => $area,
			'label'       => $label,
			'title'       => Layout::area_label( $area ) . ' · ' . $label,
			'gallons'     => $gallons,
			'schedule'    => Protocol::template_for( $building, $protocols ),
			'days'        => $days,
			'day_text'    => $day_txt,
			'tanks'       => count( $live ),
			'fish'        => $fish,
			'items'       => $items,
			'left'        => self::left( $items ),
			'copper'      => $copper,
			'flag'        => self::copper_flag( $label, $copper, self::copper_due( $items ), $today, Clean_Room::timezone(), self::copper_due( $items, true ), self::copper_late( 'b' . (int) $building['id'], $missed, $clocks, $area, $today ) ),
			// A Clean Room system whose fish ship today: the reason it has no Feed (never a line to tick).
			'fast'        => self::fast_note( $fast, $building, $label ),
			// Fish waiting for their QT start, or starting it today (0.46.36): shown, never ticked, never counted.
			'waiting'     => $waiting,
		) + ( $held_stays ? array( 'held' => self::held_note( $held_stays ) ) : array() ) + self::moved_note( $missed, $day_stays, $today ) + $lines;
	}

	/**
	 * The grey lines of a block for fish not checked in yet whose QT runs
	 * (0.46.42): one per fish order (Early_Qt::line()), never ticked, never
	 * counted; no key at all when there are none.
	 *
	 * @param array[]    $early  The water's stand-ins.
	 * @param array|null $missed Missed::room().
	 * @return array{early?: array[]}
	 */
	private static function early_note( array $early, $missed ) {
		$held = is_array( $missed ) ? array_map( 'intval', (array) ( $missed['held'] ?? array() ) ) : array();
		$done = is_array( $missed ) ? (array) ( $missed['finished'] ?? array() ) : array();
		$out  = array();
		foreach ( $early as $one ) {
			$out[] = Early_Qt::line( $one, in_array( (int) $one['id'], $held, true ), isset( $done[ (int) $one['id'] ] ) );
		}
		return $out ? array( 'early' => $out ) : array();
	}

	/**
	 * The feeding of a building that holds fish not checked in yet
	 * (0.46.42): feed_lines() of the tanks with fish and of the tanks those
	 * lines name ('uncounted': how many of the tanks hold only fish nobody
	 * has counted — never called "tanks with fish"); what the line calls the
	 * fish orders ('early': texts); and, for fish with no tank yet, done by
	 * the building's own tick ("All fed").
	 *
	 * @param array[] $live     The tanks with fish.
	 * @param array[] $tanks    Every tank of the building.
	 * @param array[] $early    Its stand-ins.
	 * @param array[] $steps    The building's schedule.
	 * @param string  $area     Its area.
	 * @param array[] $rows     The day's log rows.
	 * @param string  $today    Site date.
	 * @param int     $building Building id.
	 * @return array[]
	 */
	private static function early_feed( array $live, array $tanks, array $early, array $steps, $area, array $rows, $today, $building ) {
		$feeds = static function ( array $mine ) use ( $steps, $early, $today, $area ) {
			return array_values(
				array_filter(
					Protocol::todo( $steps, array( $early[0] ), $today, $area, $mine ),
					static function ( $item ) {
						return 'feed' === (string) $item['kind'];
					}
				)
			);
		};
		$named = array();
		$words = array();
		$loose = false;
		foreach ( $early as $one ) {
			$named  += $one['named'];
			$words[] = Early_Qt::line( $one )['feed'];
			$loose   = $loose || ! empty( $one['loose'] );
		}
		$with = array_column( $live, 'id', 'id' );
		$more = array(); // Tanks that hold only fish not counted yet.
		foreach ( $tanks as $tank ) {
			if ( isset( $named[ (int) $tank['id'] ] ) && ! isset( $with[ (int) $tank['id'] ] ) ) {
				$tank['todo'] = $feeds( self::pool( $rows, $building, array( (int) $tank['id'] ) ) );
				$live[]       = $tank;
				$more[]       = (int) $tank['id'];
			}
		}
		usort(
			$live,
			static function ( $a, $b ) {
				return (int) $a['number'] - (int) $b['number'];
			}
		);
		$lines = self::feed_lines( $live, $building );
		foreach ( $loose ? $feeds( self::pool( $rows, $building, array() ) ) : array() as $item ) {
			$at = array_search( (string) $item['key'], array_column( $lines, 'key' ), true );
			if ( false === $at ) {
				$at      = count( $lines );
				$lines[] = array(
					'key'         => (string) $item['key'],
					'label'       => (string) $item['label'],
					'kind'        => 'feed',
					'note'        => (string) $item['note'],
					'medication'  => '',
					'dose'        => '',
					'days'        => array(),
					'for'         => '',
					'done'        => true,
					'scope'       => 'feed',
					'building_id' => (int) $building,
					'tank'        => 0,
					'tanks'       => array(),
					'count'       => 0,
					'left'        => 0,
				);
			}
			$lines[ $at ]['done'] = $lines[ $at ]['done'] && ! empty( $item['done'] );
		}
		foreach ( $lines as $at => $line ) {
			$lines[ $at ]['early']     = $words;
			$lines[ $at ]['uncounted'] = count( array_intersect( array_column( $line['tanks'], 'tank_id' ), $more ) );
		}
		return $lines;
	}

	/**
	 * What the Board shows under a building's (or a temporary tank's) header
	 * for fish not checked in yet (0.46.42): one line per fish order; []
	 * when there are none.
	 *
	 * @param array  $list  build().
	 * @param string $water 'b12' / 's40'.
	 * @return string[]
	 */
	public static function early_board( array $list, $water ) {
		foreach ( (array) ( $list['blocks'] ?? array() ) as $block ) {
			if ( ! empty( $block['early'] ) && (string) $water === ( 'temp' === (string) $block['type'] ? 's' . (int) $block['setup_id'] : 'b' . (int) $block['building_id'] ) ) {
				return array_column( $block['early'], 'board' );
			}
		}
		return array();
	}

	/**
	 * The grey line of a block while a late medication run moves its bath
	 * and move day (0.46.39): { text } — "Bath and move to the Clean Room:
	 * now 12-17-26 (planned 12-16-26)." Shown, never ticked, never counted;
	 * nothing at all while nothing moved (the block as before).
	 *
	 * @param array|null $missed Missed::room().
	 * @param array[]    $stays  The block's groups on a treatment day (tank_number set).
	 * @param string     $today  Site date.
	 * @return array
	 */
	public static function moved_note( $missed, array $stays, $today ) {
		$text = is_array( $missed ) && ! empty( $missed['moves'] ) ? Missed::moved_line( (array) $missed['moves'], $stays, (string) $today ) : '';
		return '' !== $text ? array( 'moved' => array( 'text' => $text ) ) : array();
	}

	/**
	 * The line a block shows for groups whose QT has not started because
	 * no copper went in on their QT start day (0.46.39) — shown, never
	 * ticked, never counted: "QT not started (no copper yet): 6 groups of
	 * fish order 2026-14. Fed; nothing else is due for them."
	 *
	 * @param array[] $stays The held groups (tank_number set).
	 * @return array{text: string, stay_ids: int[]}
	 */
	public static function held_note( array $stays ) {
		return array(
			'text'     => __( 'QT not started (no copper yet):', 'fishotel-misc-plugin' ) . ' ' . Missed::groups_text( $stays ) . '. ' . __( 'Fed; nothing else is due for them.', 'fishotel-misc-plugin' ),
			'stay_ids' => array_values( array_map( 'intval', array_column( $stays, 'id' ) ) ),
		);
	}

	/**
	 * The line a block shows for fish whose QT starts later than they
	 * arrived (pure; 0.46.36) — null when there are none. Like the ship-day
	 * "no feeding" line it is not a thing to do: never ticked, in no count.
	 *
	 * Waiting (QT start still to come): "Waiting to start QT: 6 groups of
	 * fish order 2026-14 (Tank 611, 612, 613) — QT starts Mon 12-14-26.
	 * Fed; nothing is dosed for them yet." On the QT start day: "QT starts
	 * today: 6 groups of fish order 2026-14."
	 *
	 * @param array[] $tanks Tanks with their occupants (hydrated stays: qt_waiting, qt_start_late, day,
	 *                       qt_start_date, batch_order_ref, species, qty_live).
	 * @param string  $today Site date.
	 * @return array{text: string, start_text: string, header: string, stay_ids: int[], fish: int, days: string[], groups: array[], tank: int}|null
	 *               stay_ids / fish / groups: the WAITING groups (what "Start QT today" moves; groups as the phone's
	 *               read-back lists them); tank: the first of their tanks (the phone posts from it).
	 */
	public static function waiting_note( array $tanks, $today ) {
		$waiting  = array();
		$starting = array();
		foreach ( $tanks as $tank ) {
			foreach ( (array) ( $tank['occupants'] ?? array() ) as $stay ) {
				if ( (int) ( $stay['qty_live'] ?? 0 ) <= 0 ) {
					continue;
				}
				$stay['tank_number'] = (int) ( $tank['number'] ?? ( $stay['tank_number'] ?? 0 ) );
				if ( ! empty( $stay['qt_waiting'] ) ) {
					$waiting[] = $stay;
				} elseif ( ! empty( $stay['qt_start_late'] ) && 1 === (int) ( $stay['day'] ?? 0 ) && (string) ( $stay['qt_start_date'] ?? '' ) === (string) $today ) {
					$starting[] = $stay;
				}
			}
		}
		if ( ! $waiting && ! $starting ) {
			return null;
		}
		$days   = array();
		$ids    = array();
		$fish   = 0;
		$groups = array();
		foreach ( $waiting as $stay ) {
			$days[ (string) $stay['qt_start_date'] ] = true;
			$ids[]                                  = (int) $stay['id'];
			$fish                                  += (int) $stay['qty_live'];
			$groups[]                               = array(
				'stayId'      => (int) $stay['id'],
				'species'     => (string) ( $stay['species'] ?? '' ),
				'qtyLive'     => (int) $stay['qty_live'],
				'status'      => (string) ( $stay['status'] ?? 'in_qt' ),
				'checkinDate' => (string) ( $stay['checkin_date'] ?? '' ),
				'day'         => $stay['day'] ?? null,
				'qtWaiting'   => true,
				'tank'        => (int) $stay['tank_number'],
			);
		}
		ksort( $days );
		$days = array_keys( $days );
		$text = '';
		if ( $waiting ) {
			$one  = 1 === count( $days );
			$text = __( 'Waiting to start QT:', 'fishotel-misc-plugin' ) . ' ' . implode( '; ', self::waiting_parts( $waiting, ! $one, $today ) );
			if ( $one ) {
				/* translators: %s: date */
				$text .= ' — ' . sprintf( __( 'QT starts %s', 'fishotel-misc-plugin' ), Qt_Start::day_words( $days[0] ) );
			}
			$text .= '. ' . __( 'Fed; nothing is dosed for them yet.', 'fishotel-misc-plugin' );
		}
		$start = $starting ? __( 'QT starts today:', 'fishotel-misc-plugin' ) . ' ' . implode( '; ', self::waiting_parts( $starting, false, $today, false ) ) . '.' : '';
		return array(
			'text'       => $text,
			'start_text' => $start,
			/* translators: %s: date */
			'header'     => $days ? __( 'waiting', 'fishotel-misc-plugin' ) . ' — ' . sprintf( __( 'QT starts %s', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $days[0] ) ) : '',
			'stay_ids'   => $ids,
			'fish'       => $fish,
			'days'       => $days,
			'groups'     => $groups,
			'tank'       => $groups ? (int) $groups[0]['tank'] : 0,
		);
	}

	/**
	 * The groups of a waiting / starting line, by fish order (pure):
	 * "6 groups of fish order 2026-14 (Tank 611, 612)"; a group with no
	 * fish order by its fish ("2 × Test Goby, Tank 613").
	 *
	 * @param array[] $stays     Groups (tank_number set).
	 * @param bool    $with_day  Say each part's QT start (when they differ).
	 * @param string  $today     Site date.
	 * @param bool    $tanks     Name the tanks.
	 * @return string[]
	 */
	private static function waiting_parts( array $stays, $with_day, $today, $tanks = true ) {
		$by    = array();
		$loose = array();
		foreach ( $stays as $stay ) {
			$ref = (string) ( $stay['batch_order_ref'] ?? '' );
			$key = $ref . '|' . ( $with_day ? (string) ( $stay['qt_start_date'] ?? '' ) : '' );
			if ( '' === $ref ) {
				$loose[] = Qt_Start::group_name( $stay ) . ( $with_day ? ' (' . Qt_Start::phrase( (string) $stay['qt_start_date'], $today, true ) . ')' : '' );
				continue;
			}
			$by[ $key ][] = $stay;
		}
		$parts = array();
		foreach ( $by as $key => $list ) {
			list( $ref, $day ) = explode( '|', $key, 2 );
			$nums              = array();
			foreach ( $list as $stay ) {
				if ( ! empty( $stay['tank_number'] ) ) {
					$nums[ (int) $stay['tank_number'] ] = true;
				}
			}
			ksort( $nums );
			/* translators: 1: groups, 2: fish order ref */
			$part = sprintf( _n( '%1$d group of fish order %2$s', '%1$d groups of fish order %2$s', count( $list ), 'fishotel-misc-plugin' ), count( $list ), $ref );
			if ( $tanks && $nums ) {
				/* translators: %s: tank numbers */
				$part .= ' (' . sprintf( __( 'Tank %s', 'fishotel-misc-plugin' ), implode( ', ', array_keys( $nums ) ) ) . ')';
			}
			if ( '' !== $day ) {
				$part .= ' — ' . Qt_Start::phrase( $day, $today, true );
			}
			$parts[] = $part;
		}
		return array_merge( $parts, $loose );
	}

	/**
	 * Why a system has no Feed today, in words — or null on a day it is
	 * fed (Feeding::block()).
	 *
	 * @param array  $fast     Feeding::plan().
	 * @param array  $building Building.
	 * @param string $label    Its name.
	 * @return array|null
	 */
	private static function fast_note( array $fast, array $building, $label ) {
		$why = $fast ? Feeding::for_building( $fast, $building ) : null;
		return null !== $why ? Feeding::block( $label, $why ) : null;
	}

	/**
	 * The block of one temporary tank that is set up: its own water, its
	 * own schedule, its own clock. Its lines are the tank's own to-do.
	 *
	 * @param array   $tank     Hydrated slot (setup, occupants, todo, copper).
	 * @param string  $today    Site date.
	 * @param array   $settings Settings (copper_floor).
	 * @param array[] $rows     The day's log rows (a copper dose after a low reading).
	 * @return array
	 */
	public static function temp_block( array $tank, $today, array $settings, array $rows = array(), $missed = null, array $early = array() ) {
		$setup   = (array) $tank['setup'];
		$gallons = (int) ( $setup['gallons'] ?? 0 );
		$fish    = 0;
		$groups  = 0;
		$held    = is_array( $missed ) ? array_flip( array_map( 'intval', (array) ( $missed['held'] ?? array() ) ) ) : array();
		$held_stays = array();
		$day_stays  = array();
		foreach ( (array) ( $tank['occupants'] ?? array() ) as $stay ) {
			if ( (int) ( $stay['qty_live'] ?? 0 ) > 0 ) {
				$fish += (int) $stay['qty_live'];
				$groups++;
				$stay['tank_number'] = (int) ( $tank['number'] ?? 0 );
				if ( isset( $held[ (int) ( $stay['id'] ?? 0 ) ] ) ) {
					$held_stays[] = $stay;
				} else {
					$day_stays[] = $stay;
				}
			}
		}

		$items = array();
		foreach ( (array) ( $tank['todo'] ?? array() ) as $raw ) {
			$names   = self::names( (string) $raw['label'], (string) $raw['kind'], $gallons );
			$items[] = array(
				'key'         => (string) $raw['key'],
				'label'       => (string) $raw['label'],
				'kind'        => (string) $raw['kind'],
				'note'        => (string) ( $raw['note'] ?? '' ),
				'medication'  => $names['medication'],
				'dose'        => $names['dose'],
				'days'        => null !== ( $raw['day'] ?? null ) ? array( (int) $raw['day'] ) : array(),
				'for'         => '',
				'done'        => ! empty( $raw['done'] ),
				'scope'       => 'tank',
				'building_id' => (int) $tank['building_id'],
				'tank'        => (int) $tank['number'],
			);
		}

		$label  = Layout::tank_label( $tank );
		$name   = trim( (string) ( $setup['name'] ?? '' ) );
		$copper = self::after_dose( self::system_copper( array( $tank ), (float) ( $settings['copper_floor'] ?? 0 ) ), self::setup_rows( $rows, (int) $tank['id'], (int) ( $setup['id'] ?? 0 ) ) );
		$day    = Temp_Tanks::day( $setup, $today );
		$water  = 's' . (int) ( $setup['id'] ?? 0 );
		$steps  = (array) ( is_array( $missed ) && isset( $missed['water_steps'][ $water ] ) ? $missed['water_steps'][ $water ] : ( $setup['steps'] ?? array() ) ); // As temp_todo().

		return array(
			'type'        => 'temp',
			'building_id' => (int) $tank['building_id'],
			'tank_id'     => (int) $tank['id'],
			'number'      => (int) $tank['number'],
			'slot'        => Layout::slot_of( $tank ),
			'setup_id'    => (int) ( $setup['id'] ?? 0 ),
			'area'        => Layout::TEMP_AREA,
			'label'       => $label,
			'title'       => $label . ( '' !== $name ? ' · ' . $name : '' ),
			'name'        => $name,
			'kind'        => Temp_Tanks::kind( $setup['kind'] ?? '' ),
			'kind_label'  => Temp_Tanks::kind_label( $setup['kind'] ?? '' ),
			'purpose'     => (string) ( $setup['purpose'] ?? '' ),
			'gallons'     => $gallons,
			'schedule'    => Temp_Tanks::schedule_label( $setup ),
			'days'        => null !== $day && $day >= 1 ? array( $day ) : array(),
			'day_text'    => Temp_Tanks::day_text( $setup, $today ),
			'tanks'       => $fish > 0 ? 1 : 0,
			'fish'        => $fish,
			'groups'      => $groups,
			'items'       => $items,
			'left'        => self::left( $items ),
			'copper'      => $copper,
			'flag'        => self::copper_flag( $label . ( '' !== $name ? ' · ' . $name : '' ), $copper, self::copper_due( $items ), $today, Clean_Room::timezone(), self::copper_due( $items, true ), self::copper_late( $water, $missed, null === $day ? array() : array( array( 'day' => $day, 'steps' => $steps ) ), '', $today ) ),
			// A clean temporary tank a shipping fish is in: the reason it has no Feed.
			'fast'        => isset( $tank['fast'] ) && is_array( $tank['fast'] ) ? $tank['fast'] : null,
			// A quarantine temporary tank with fish waiting for their QT start: shown, never counted.
			'waiting'     => self::waiting_note( array( $tank ), $today ),
		) + ( $held_stays ? array( 'held' => self::held_note( $held_stays ) ) : array() ) + self::moved_note( $missed, $day_stays, $today ) + self::early_note( $early, $missed );
	}

	/**
	 * Everything due today, by water system.
	 *
	 * @param array[] $buildings Buildings (id, area, number, name, status, schedule, system_gallons, own_water).
	 * @param array[] $tanks     Every tank with its occupants, its own to-do, its last copper reading and —
	 *                           a slot — its setup.
	 * @param array   $protocols Settings::protocols().
	 * @param array[] $rows      The day's log rows (tank_id, building_id, kind, value, note, setup_id).
	 * @param string  $today     Site date.
	 * @param array   $settings  Settings (copper_floor).
	 * @param array   $fast      Feeding::plan(): the waters that go without food today (empty = none). Their
	 *                           tanks come without the open Feed already; here each gets its reason
	 *                           (the block's 'fast' — shown, never ticked, never counted) and the list its
	 *                           own ('fast': text, hint, words).
	 * @param array|null $missed Missed::room().
	 * @param array[]    $early  Early_Qt::stand_ins(): fish not checked in yet whose QT runs (0.46.42).
	 * @return array{date: string, blocks: array[], left: int, total: int, all_done: bool, flags: array[], fast: array|null}
	 */
	public static function build( array $buildings, array $tanks, array $protocols, array $rows, $today, array $settings = array(), array $fast = array(), $missed = null, array $early = array() ) {
		$by_building = array();
		foreach ( $tanks as $tank ) {
			if ( 'offline' === (string) ( $tank['status'] ?? 'active' ) ) {
				continue;
			}
			$by_building[ (int) ( $tank['building_id'] ?? 0 ) ][] = $tank;
		}

		$quarantine = array();
		$temporary  = array();
		$clean      = array();
		foreach ( Layout::sort_buildings( $buildings ) as $building ) {
			// Coming soon, or offline: no block of its own — unless something
			// lives there all the same. Fish are fish, whatever the layout says.
			$active = 'active' === (string) ( $building['status'] ?? 'active' );
			$mine   = isset( $by_building[ (int) $building['id'] ] ) ? $by_building[ (int) $building['id'] ] : array();

			if ( Layout::is_own_water( $building ) ) {
				foreach ( Temp_Tanks::slots( $mine ) as $tank ) {
					if ( ! empty( $tank['setup'] ) ) {
						$temporary[] = self::temp_block( $tank, $today, $settings, $rows, $missed, $early ? Early_Qt::in_water( $early, 's' . (int) ( $tank['setup']['id'] ?? 0 ) ) : array() );
					}
				}
				continue;
			}

			$block = self::system_block( $building, $mine, $protocols, $rows, $today, $settings, $fast, $missed, $early ? Early_Qt::in_water( $early, 'b' . (int) $building['id'] ) : array() );
			if ( null === $block && ! $active ) {
				continue;
			}
			if ( 'spa' === (string) $building['area'] ) {
				// Every quarantine system has its block, with fish or without.
				$quarantine[] = null !== $block ? $block : self::empty_block( $building, $mine, $protocols, $settings );
			} elseif ( null !== $block && ( $block['items'] || ! empty( $block['fast'] ) ) ) {
				// Something is due — or nothing is, because its fish ship today: the block says so.
				$clean[] = $block;
			}
		}

		$blocks  = array_merge( $quarantine, $temporary, $clean );
		$left    = 0;
		$total   = 0;
		$flags   = array();
		$fasting = array();
		foreach ( $blocks as $block ) {
			$left  += (int) $block['left'];
			$total += count( $block['items'] );
			if ( ! empty( $block['flag'] ) ) {
				$flags[] = $block['flag'];
			}
			if ( ! empty( $block['fast'] ) ) {
				$fasting[] = (string) $block['label'];
			}
		}

		return array(
			'date'     => (string) $today,
			'blocks'   => $blocks,
			'left'     => $left,
			'total'    => $total,
			'all_done' => $total > 0 && 0 === $left,
			'flags'    => $flags,
			'fast'     => self::list_fast( $fast, $fasting ),
		);
	}

	/**
	 * The reason a building's block gives for having no Feed today ('' on
	 * a day it is fed) — what its Board card shows too.
	 *
	 * @param array $list        build().
	 * @param int   $building_id Building id.
	 * @return string
	 */
	public static function fast_text( array $list, $building_id ) {
		foreach ( (array) ( $list['blocks'] ?? array() ) as $block ) {
			if ( 'system' === (string) ( $block['type'] ?? '' ) && (int) ( $block['building_id'] ?? 0 ) === (int) $building_id ) {
				return isset( $block['fast']['text'] ) ? (string) $block['fast']['text'] : '';
			}
		}
		return '';
	}

	/**
	 * What the day's list says about feeding on a ship day, or null on a
	 * day every tank is fed: text — the sentence at the top when a
	 * shipping fish is in no tank the site knows ('' otherwise) —, hint —
	 * how to end that —, and words — the few another screen adds to the
	 * count ("no feeding in Clean Room 2 (ship day)").
	 *
	 * @param array    $fast   Feeding::plan().
	 * @param string[] $labels The names of the blocks that go without food.
	 * @return array{text: string, hint: string, words: string}|null
	 */
	private static function list_fast( array $fast, array $labels ) {
		if ( ! $fast || ! Feeding::is_on( $fast ) ) {
			return null;
		}
		$text  = Feeding::list_notice( $fast );
		$words = Feeding::today_words( $fast, $labels );
		if ( '' === $text && '' === $words ) {
			return null;
		}
		return array(
			'text'  => $text,
			'hint'  => '' !== $text ? Feeding::list_hint() : '',
			'words' => $words,
		);
	}

	/**
	 * A quarantine system with no fish in it: its block still stands, so
	 * the list shows the whole room.
	 *
	 * @param array   $building  Building.
	 * @param array[] $tanks     Its tanks.
	 * @param array   $protocols Settings::protocols().
	 * @param array   $settings  Settings.
	 * @return array
	 */
	private static function empty_block( array $building, array $tanks, array $protocols, array $settings ) {
		$area  = (string) ( $building['area'] ?? '' );
		$label = Layout::building_label( $building );
		return array(
			'type'        => 'system',
			'building_id' => (int) $building['id'],
			'number'      => (int) $building['number'],
			'area'        => $area,
			'label'       => $label,
			'title'       => Layout::area_label( $area ) . ' · ' . $label,
			'gallons'     => Layout::system_gallons( $building, $tanks ),
			'schedule'    => Protocol::template_for( $building, $protocols ),
			'days'        => array(),
			'day_text'    => '',
			'tanks'       => 0,
			'fish'        => 0,
			'items'       => array(),
			'left'        => 0,
			'copper'      => self::system_copper( $tanks, (float) ( $settings['copper_floor'] ?? 0 ) ),
			'flag'        => null,
			'fast'        => null,
			'waiting'     => null,
		);
	}

	/**
	 * One truth: every step the system has done is done on each tank of
	 * that building too — whichever tank, or the list, it was ticked on.
	 * A slot keeps its own to-do: it shares water with nobody.
	 *
	 * @param array[] $tanks Tanks with their own to-do.
	 * @param array   $list  build().
	 * @return array[]
	 */
	public static function overlay( array $tanks, array $list ) {
		$done = array();
		foreach ( (array) ( $list['blocks'] ?? array() ) as $block ) {
			if ( 'system' !== (string) $block['type'] ) {
				continue;
			}
			foreach ( $block['items'] as $item ) {
				if ( 'system' === (string) $item['scope'] && ! empty( $item['done'] ) ) {
					$done[ (int) $block['building_id'] ][ (string) $item['key'] ] = true;
				}
			}
		}
		if ( ! $done ) {
			return $tanks;
		}

		foreach ( $tanks as $t => $tank ) {
			$building = (int) ( $tank['building_id'] ?? 0 );
			if ( ! isset( $done[ $building ] ) || Layout::is_slot( $tank ) ) {
				continue;
			}
			foreach ( (array) ( $tank['todo'] ?? array() ) as $i => $item ) {
				if ( 'feed' !== (string) $item['kind'] && empty( $item['done'] ) && isset( $done[ $building ][ Protocol::tick_key( (string) $item['label'] ) ] ) ) {
					$tanks[ $t ]['todo'][ $i ]['done'] = true;
				}
			}
		}

		return $tanks;
	}

	/* ============================================================== */
	/*  Ticking a line                                                 */
	/* ============================================================== */

	/**
	 * A tick's key as a page posted it, as the key again: cleaned as any
	 * posted text is — and a lone "<" given back, because
	 * sanitize_text_field() returns it as an entity and the step's own
	 * name ("Keep salinity < 1.015") has it as typed; without this such a
	 * step could be ticked for ever and never be done.
	 *
	 * @param mixed $key Raw posted key.
	 * @return string Protocol::tick_key() form ('' when there is none).
	 */
	public static function posted_key( $key ) {
		$key = is_scalar( $key ) ? sanitize_text_field( (string) $key ) : '';
		return Protocol::tick_key( (string) substr( str_replace( '&lt;', '<', $key ), 0, 160 ) );
	}

	/**
	 * Tick one line of the list: `scope` system — once for the whole
	 * building (its key on the building's log; every tank of it then
	 * shows it done) — or tank — one tank's own line (a temporary tank's
	 * step, or one tank's feeding). The caller has checked the capability
	 * and the nonce.
	 *
	 * @param object $store Store (or stand-in) with building(), tank_by_number(), log_building(), log_tank().
	 * @param array  $raw   scope (system|tank), building (id) or tick_tank (the tank's number — not `tank`,
	 *                      which is the page the phone is on), key, kind, label; shown (0.46.40, the desk: what the
	 *                      line suggested per medication — only for what is on the shelf, Shelf_Book::ticked()).
	 * @param array  $base  actor_id, source.
	 * @return array message, event_ids — or error.
	 */
	public static function tick( $store, array $raw, array $base ) {
		$key   = self::posted_key( $raw['key'] ?? '' );
		$kind  = isset( $raw['kind'] ) && is_scalar( $raw['kind'] ) ? sanitize_key( (string) $raw['kind'] ) : '';
		$label = isset( $raw['label'] ) && is_scalar( $raw['label'] ) ? substr( str_replace( '&lt;', '<', sanitize_text_field( (string) $raw['label'] ) ), 0, 80 ) : '';
		$scope = isset( $raw['scope'] ) && is_scalar( $raw['scope'] ) ? sanitize_key( (string) $raw['scope'] ) : '';

		if ( '' === $key ) {
			return array( 'error' => __( 'Nothing to tick.', 'fishotel-misc-plugin' ) );
		}
		if ( ! in_array( $kind, self::TICK_KINDS, true ) ) {
			$kind = 'other';
		}
		$log = array_merge(
			$base,
			array(
				'kind' => $kind,
				'note' => $key,
			)
		);

		if ( 'system' === $scope ) {
			$building = $store->building( isset( $raw['building'] ) && is_scalar( $raw['building'] ) ? (int) $raw['building'] : 0 );
			if ( ! $building || 'active' !== (string) $building['status'] ) {
				return array( 'error' => __( 'That building is not in the layout.', 'fishotel-misc-plugin' ) );
			}
			if ( Layout::is_own_water( $building ) ) {
				return array( 'error' => __( 'A temporary tank is its own water — tick it on that tank.', 'fishotel-misc-plugin' ) );
			}
			$id = $store->log_building( (int) $building['id'], $log );
			if ( ! $id ) {
				return array( 'error' => __( 'That could not be saved. Try again.', 'fishotel-misc-plugin' ) );
			}
			Shelf_Book::ticked( $store, (int) $id, $kind, $key, (int) $building['id'], 0, is_array( $raw['shown'] ?? null ) ? $raw['shown'] : array() );
			return array(
				/* translators: 1: to-do item, 2: building label */
				'message'   => sprintf( __( 'Done: %1$s · %2$s, whole system', 'fishotel-misc-plugin' ), '' !== $label ? $label : $key, Layout::building_label( $building ) ),
				'event_ids' => array(),
			);
		}

		$tank = $store->tank_by_number( isset( $raw['tick_tank'] ) && is_scalar( $raw['tick_tank'] ) ? (int) $raw['tick_tank'] : 0 );
		if ( ! $tank || 'offline' === (string) $tank['status'] ) {
			return array( 'error' => __( 'That tank is not in the layout.', 'fishotel-misc-plugin' ) );
		}
		$refused = Temp_Tanks::destination_error( $tank );
		if ( '' !== $refused ) {
			return array( 'error' => $refused );
		}
		$id = $store->log_tank( (int) $tank['id'], $log );
		if ( ! $id ) {
			return array( 'error' => __( 'That could not be saved. Try again.', 'fishotel-misc-plugin' ) );
		}
		Shelf_Book::ticked( $store, (int) $id, $kind, $key, 0, (int) $tank['id'], is_array( $raw['shown'] ?? null ) ? $raw['shown'] : array() );
		return array(
			/* translators: 1: to-do item, 2: tank label */
			'message'   => sprintf( __( 'Done: %1$s · %2$s', 'fishotel-misc-plugin' ), '' !== $label ? $label : self::key_label( $key ), Layout::tank_label( $tank ) ),
			'event_ids' => array(),
		);
	}

	/* ============================================================== */
	/*  The count other sections read                                  */
	/* ============================================================== */

	/**
	 * "Tanks: 3 things to do" / "Tanks: all done" / "Tanks: nothing due
	 * today" — the one line another screen needs.
	 *
	 * @param array $list build().
	 * @return string
	 */
	public static function headline( array $list ) {
		$left  = (int) ( $list['left'] ?? 0 );
		$total = (int) ( $list['total'] ?? 0 );
		if ( 0 === $total ) {
			return __( 'Tanks: nothing due today', 'fishotel-misc-plugin' );
		}
		if ( 0 === $left ) {
			return __( 'Tanks: all done', 'fishotel-misc-plugin' );
		}
		/* translators: %d: things left to do */
		return sprintf( _n( 'Tanks: %d thing to do', 'Tanks: %d things to do', $left, 'fishotel-misc-plugin' ), $left );
	}

	/**
	 * The one line the Today section shows (pure): "Tanks: 3 things to
	 * do" with the copper flags beside it and a link to the list, "Tanks:
	 * all done" once everything is ticked — and null on a day with
	 * nothing due at all, so a room without fish adds no line.
	 *
	 * On a day a Clean Room system goes without food because its fish
	 * ship, the count leaves those feeds out and the line says so in a few
	 * words ("no feeding in Clean Room 2 (ship day)") — also when nothing
	 * else is due, so the missing Feed is never a riddle.
	 *
	 * @param array $summary summary().
	 * @return array{key: string, text: string, detail: string, url: string, count: int, tone: string}|null
	 */
	public static function today_line( array $summary ) {
		$fast = trim( (string) ( $summary['fast'] ?? '' ) );
		if ( (int) ( $summary['total'] ?? 0 ) <= 0 && '' === $fast ) {
			return null;
		}
		$flags  = (int) ( $summary['flags'] ?? 0 );
		$left   = (int) ( $summary['left'] ?? 0 );
		$detail = array();
		if ( $flags > 0 ) {
			/* translators: %d: copper flags */
			$detail[] = sprintf( _n( '%d copper warning', '%d copper warnings', $flags, 'fishotel-misc-plugin' ), $flags );
		}
		if ( '' !== $fast ) {
			$detail[] = $fast;
		}
		$missed = (int) ( $summary['missed'] ?? 0 );
		if ( $missed > 0 ) {
			$detail[] = Missed::count_text( $missed ); // What was missed in quarantine (0.46.39): "3 missed", and the line turns red.
		}
		return array(
			'key'    => self::TODAY_LINE_KEY,
			'group'  => 'fish-room',
			'text'   => (string) ( $summary['text'] ?? '' ),
			'detail' => implode( ' · ', $detail ),
			'url'    => (string) ( $summary['url'] ?? '' ),
			'count'  => $left,
			'tone'   => $flags > 0 || $missed > 0 ? 'bad' : ( $left > 0 ? 'todo' : 'done' ),
		);
	}

	/**
	 * The Today section's lines with this section's one added (pure): a
	 * line already there under the same key is replaced, never doubled.
	 *
	 * @param mixed      $lines What the filter carries so far.
	 * @param array|null $line  today_line(), or null for none.
	 * @return array[]
	 */
	public static function with_today_line( $lines, $line ) {
		$out = array();
		foreach ( is_array( $lines ) ? $lines : array() as $existing ) {
			if ( is_array( $existing ) && self::TODAY_LINE_KEY === (string) ( $existing['key'] ?? '' ) ) {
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
	 * How many of the list's copper flags are warnings: a reading below the
	 * floor, or a test day that went by without one. A test that is simply
	 * due today is one of the day's things to do, never a warning (0.46.43).
	 *
	 * @param array $list The day's list ('flags').
	 * @return int
	 */
	public static function copper_warnings( array $list ) {
		$n = 0;
		foreach ( (array) ( $list['flags'] ?? array() ) as $flag ) {
			$n += ! empty( $flag['low'] ) || ! empty( $flag['overdue'] ) ? 1 : 0;
		}
		return $n;
	}

	/**
	 * What the count is offered as: how many things are left and in all,
	 * the copper flags, the one line and where the list is.
	 *
	 * @param array  $list build().
	 * @param string $url  The Board's To do tab.
	 * @return array{left: int, total: int, all_done: bool, flags: int, text: string, url: string, fast: string, pull?: array}
	 *         fast: "no feeding in Clean Room 2 (ship day)" on a day a clean system goes without food
	 *         because its fish ship (those feeds are in neither left nor total), else ''.
	 *         pull: on a day with fish to pull (0.46.28.1), Reserve::pull_count() with its words — text
	 *         ("8 fish from 3 tanks for 3 boxes"), left_text ("6 not shipped yet" / "All shipped"),
	 *         unknown_text ("1 fish has no known tank. Open the pull list and…" / '') — and url, the To do tab opened at Pull today;
	 *         absent on any other day.
	 */
	public static function summary( array $list, $url = '' ) {
		$pull = is_array( $list['pull'] ?? null ) ? Reserve::pull_count( $list['pull'] ) : null;
		if ( is_array( $pull ) ) {
			$pull['text']         = Reserve::pull_count_text( $pull );
			$pull['left_text']    = Reserve::pull_left_text( $pull );
			$pull['unknown_text'] = Reserve::pull_unknown_text( $pull );
			$pull['url']          = '' !== (string) $url ? (string) $url . '#' . self::PULL_ANCHOR : '';
		}
		$out = array(
			'left'     => (int) ( $list['left'] ?? 0 ),
			'total'    => (int) ( $list['total'] ?? 0 ),
			'all_done' => ! empty( $list['all_done'] ),
			'flags'    => self::copper_warnings( $list ),
			'text'     => self::headline( $list ),
			'url'      => (string) $url,
			'fast'     => isset( $list['fast']['words'] ) ? (string) $list['fast']['words'] : '',
		);
		if ( is_array( $pull ) ) {
			$out['pull'] = $pull; // Only on a day with fish to pull: the shape is otherwise as before.
		}
		if ( (int) ( $list['missed']['count'] ?? 0 ) > 0 ) {
			$out['missed'] = (int) $list['missed']['count']; // What was missed in quarantine (0.46.39); absent on a day with nothing.
		}
		return $out;
	}
}
