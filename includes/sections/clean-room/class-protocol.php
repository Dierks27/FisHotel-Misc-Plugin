<?php
/**
 * Clean Room protocol — PURE: the treatment schedules as editable, named
 * templates (steps with a day offset, a label, a kind, an optional repeat
 * and an optional "where"), and the daily to-do one of them generates for
 * a tank from the stays in it.
 *
 * Nothing about a schedule is hard-coded: the seeds below are the five
 * schedules of Jeff's workbook (Treatment Schedule tab) — "14 Day CM" (the
 * default, the column every 2026 batch since August runs: copper to 2.0
 * on arrival and 2.4 the next day, then held at 2.25 or higher with a
 * daily test; Metronidazole every other day, six times; Praziquantel
 * twice; a bath and the move to the Clean Room on the sixteenth day),
 * "14 Day CF" and "Xtra 14 Day CF" (copper + formalin), "CQ" (copper +
 * chloroquine) and "Trifecta" (the antibiotics for sick fish). Each Spa
 * building runs one of them (fh_buildings.schedule, else the default);
 * they are edited in Settings → Protocol.
 *
 * The option (OPTION_KEY) holds { default: name, templates: { name:
 * steps[] } }; an older option that was a bare steps array is read as the
 * "14 Day CM" template (normalize_option()).
 *
 * Day numbers follow Replay::day_number(): day 1 is the check-in day.
 * The workbook counts the arrival day as day 0, so site day = sheet day + 1.
 * A step is due on day d when d == day, or when it repeats (every > 0)
 * and d >= day, (d − day) % every == 0 and d <= until (when set).
 *
 * A step's day can also be a RULE (0.46.41): "the first Wednesday after QT
 * start" or "6 days after <a step above it>". The step then carries 'rule'
 * beside its ordinary keys, and resolve() — the one place that does — turns
 * the schedule plus a group's QT start into ordinary steps with day numbers.
 * Everything else reads day numbers only. Its stored day (and until) is the
 * latest the rule can give, day 8 for a weekday, so a version that does not
 * know the rule still has a sane day number.
 *
 * Doses: the medications are an editable list now (Medications — Settings
 * → Medications); MEDICATIONS and DOSE_RATES below are the fixed list it
 * is seeded from, so nothing changes until somebody edits it. The
 * medication helpers here (medication_key(), medication_label(),
 * dose_suggestion(), dose_text()) keep their signatures — the Store and
 * the workbook import call them — and answer from the list in use. A dose
 * logged today whose medication matches a due dose step's label ticks
 * that step, as a copper reading ticks the copper test; the sum behind a
 * dose is Dose::plan().
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room;

defined( 'ABSPATH' ) || exit;

// The medication list and the dose maths the helpers below answer from:
// loaded here, so whatever loads the protocol has them (Clean_Room::load()
// and the tests name this file only).
require_once __DIR__ . '/class-medications.php';
require_once __DIR__ . '/class-dose.php';

/**
 * Class Protocol
 */
class Protocol {

	/**
	 * Option holding the template (Settings reads / writes it).
	 *
	 * @var string
	 */
	const OPTION_KEY = 'fishotel_cleanroom_protocol';

	const KINDS  = array( 'feed', 'dose', 'test', 'water_change', 'other' );
	const WHERES = array( 'any', 'spa', 'clean' );

	const MAX_STEPS     = 60;
	const MAX_DAY       = 120;
	const MAX_TEMPLATES = 20;
	const MAX_NAME      = 40;

	/**
	 * The latest day "the first <weekday> after QT start" can be (a QT that
	 * starts on that weekday: seven days later). The day number such a step
	 * is stored with.
	 *
	 * @var int
	 */
	const LAST_WEEKDAY = 8;

	/**
	 * A Monday: the seven days from it are one QT start of each weekday
	 * (what week_line() and the schedule-wide questions are worked out on).
	 *
	 * @var string
	 */
	const A_MONDAY = '2024-01-01';

	/**
	 * The template a building without one runs, and the first seed.
	 *
	 * @var string
	 */
	const DEFAULT_TEMPLATE = '14 Day CM';

	/**
	 * The seeded template names, in the order Settings lists them.
	 *
	 * @var string[]
	 */
	const TEMPLATE_NAMES = array( '14 Day CM', '14 Day CF', 'Xtra 14 Day CF', 'CQ', 'Trifecta' );

	/**
	 * The fixed list the editable one (Medications) is seeded from: key =>
	 * label, short label, the unit the amount was usually in, and the
	 * aliases a step label or a log note may use (matched as whole words,
	 * case-insensitively). Read the list in use through Medications, not
	 * this constant.
	 *
	 * @var array<string, array{label: string, short: string, unit: string, aliases: string[]}>
	 */
	const MEDICATIONS = array(
		'copper'       => array(
			'label'   => 'Copper Power',
			'short'   => 'Copper',
			'unit'    => 'ml',
			'aliases' => array( 'copper power', 'copper', 'cu' ),
		),
		'metro'        => array(
			'label'   => 'Metronidazole',
			'short'   => 'Metro',
			'unit'    => 'g',
			'aliases' => array( 'metronidazole', 'metro' ),
		),
		'prazi'        => array(
			'label'   => 'Praziquantel',
			'short'   => 'Prazi',
			'unit'    => 'g',
			'aliases' => array( 'praziquantel', 'prazi' ),
		),
		'formalin'     => array(
			'label'   => 'Formalin',
			'short'   => 'Formalin',
			'unit'    => 'ml',
			'aliases' => array( 'formalin' ),
		),
		'chloroquine'  => array(
			'label'   => 'Chloroquine',
			'short'   => 'Chloroquine',
			'unit'    => 'g',
			'aliases' => array( 'chloroquine', 'cp', 'cq' ),
		),
		'fenbendazole' => array(
			'label'   => 'Fenbendazole',
			'short'   => 'Fenben',
			'unit'    => 'g',
			'aliases' => array( 'fenbendazole', 'fenben' ),
		),
		'salt'         => array(
			'label'   => 'Salt',
			'short'   => 'Salt',
			'unit'    => 'tsp',
			'aliases' => array( 'salt' ),
		),
	);

	/**
	 * The fixed rates the seed's are (Medications::SEED_RATES says the same
	 * amounts the way the shop does): grams or millilitres per gallon, in
	 * MEDICATIONS' unit — Metronidazole 25 mg/gal, Praziquantel 9.5 mg/gal,
	 * Formalin 1 ml per 10 gal, Chloroquine 10 mg/gal, Fenbendazole 1 g per
	 * 100 gal. Copper is not here: it is dosed to a level (0.692 ml per
	 * gallon per 1.0 ppm, Medications::COPPER_RATE).
	 *
	 * @var array<string, float>
	 */
	const DOSE_RATES = array(
		'metro'        => 0.025,
		'prazi'        => 0.0095,
		'formalin'     => 0.1,
		'chloroquine'  => 0.010,
		'fenbendazole' => 0.01,
	);

	/**
	 * The units an amount may be typed in (Medications::UNITS).
	 *
	 * @var string[]
	 */
	const UNITS = Medications::UNITS;

	/**
	 * The seed: the workbook's "14 Day CM" schedule, one day later than the
	 * sheet's numbering (sheet day 0 = check-in = site day 1).
	 *
	 * @return array[]
	 */
	public static function seed() {
		return array(
			self::feed_step(),
			self::step( 'Copper Power to 2.0', 'dose', 1, 0, null, 'spa', 'check-in day: bring copper to 2.0 (the sheet\'s day 0)' ),
			self::step( 'Copper Power to 2.4', 'dose', 2, 0, null, 'spa', 'raise to 2.4, then hold at 2.25 or higher — 2.5 is the target' ),
			self::step( 'Copper test', 'test', 2, 1, 15, 'spa', 'hold at 2.25 or higher, target 2.5 — log it: "521 copper 2.4"' ),
			self::step( 'Metronidazole', 'dose', 2, 2, 12, 'spa', 'six treatments, every other day; 25 mg per gallon (5.1 g on the 205-gallon system, 2.5 g on the 100)' ),
			self::step( 'Praziquantel 1', 'dose', 8, 0, null, 'any', 'flukes, first treatment; 9.5 mg per gallon (about 2 g on 205 gallons)' ),
			self::step( 'Praziquantel 2', 'dose', 14, 0, null, 'any', 'flukes, second treatment' ),
			self::step( 'Bath, then move to the Clean Room', 'water_change', 16, 0, null, 'spa', 'freshwater or formalin bath; copper comes off and observation starts in the Clean Room (the sheet\'s day 15)' ),
		);
	}

	/**
	 * The daily feeding step every template starts with.
	 *
	 * @return array
	 */
	public static function feed_step() {
		return self::step( 'Feed', 'feed', 1, 1, null, 'any', 'every tank with fish, every day' );
	}

	/**
	 * The five seeded templates in order: "14 Day CM" (seed()), then the
	 * sheet's other columns translated with site day = sheet day + 1.
	 *
	 * @return array<string, array[]> name => steps.
	 */
	public static function templates() {
		$copper = array(
			self::step( 'Copper Power to 2.0', 'dose', 1, 0, null, 'spa', 'check-in day: bring copper to 2.0 (the sheet\'s day 0)' ),
			self::step( 'Copper Power to 2.4', 'dose', 2, 0, null, 'spa', 'raise to 2.4, then hold at 2.25 or higher — 2.5 is the target' ),
			self::step( 'Copper test', 'test', 2, 1, 15, 'spa', 'hold at 2.25 or higher, target 2.5 — log it: "521 copper 2.4"' ),
		);

		return array(
			'14 Day CM'      => self::seed(),
			'14 Day CF'      => array_merge(
				array( self::feed_step() ),
				$copper,
				array(
					self::step( 'Formalin', 'dose', 5, 1, 14, 'spa', 'daily, 1 ml per 10 gallons (20 ml on the 205-gallon system, 10 ml on the 100) — the sheet\'s days 4–13' ),
					self::step( 'Praziquantel 1', 'dose', 7, 0, null, 'any', 'flukes, first treatment; 9.5 mg per gallon (about 2 g on 205 gallons)' ),
					self::step( 'Praziquantel 2', 'dose', 12, 0, null, 'any', 'flukes, second treatment' ),
					self::step( 'Praziquantel 3', 'dose', 14, 0, null, 'any', 'flukes, third treatment' ),
					self::step( 'Move to the Clean Room', 'other', 15, 0, null, 'spa', 'copper comes off and observation starts in the Clean Room (the sheet\'s day 14)' ),
				)
			),
			'Xtra 14 Day CF' => array_merge(
				array( self::feed_step() ),
				$copper,
				array(
					self::step( 'Formalin', 'dose', 1, 1, 14, 'spa', 'daily from the check-in day, 1 ml per 10 gallons (20 ml on the 205-gallon system) — the sheet\'s days 0–13' ),
					self::step( 'Praziquantel 1', 'dose', 6, 0, null, 'any', 'flukes, first treatment; 9.5 mg per gallon (about 2 g on 205 gallons)' ),
					self::step( 'Praziquantel 2', 'dose', 11, 0, null, 'any', 'flukes, second treatment' ),
					self::step( 'Praziquantel 3', 'dose', 13, 0, null, 'any', 'flukes, third treatment' ),
					self::step( 'Move to the Clean Room', 'other', 15, 0, null, 'spa', 'copper comes off and observation starts in the Clean Room (the sheet\'s day 14)' ),
				)
			),
			'CQ'             => array_merge(
				array( self::feed_step() ),
				$copper,
				array(
					self::step( 'Chloroquine 40 mg/gal', 'dose', 3, 0, null, 'spa', 'the loading dose: 40 mg per gallon (8.2 g on the 205-gallon system) — the sheet\'s day 2' ),
					self::step( 'Chloroquine 12 mg/gal', 'dose', 6, 2, 12, 'spa', 'every other day, 12 mg per gallon (2.5 g on 205 gallons) — the sheet\'s days 5, 7, 9, 11' ),
					self::step( 'Chloroquine 6 mg/gal', 'dose', 14, 0, null, 'spa', 'the last, half dose: 6 mg per gallon — the sheet\'s day 13' ),
					self::step( 'Praziquantel 1', 'dose', 7, 0, null, 'any', 'flukes, first treatment; 9.5 mg per gallon (about 2 g on 205 gallons)' ),
					self::step( 'Praziquantel 2', 'dose', 11, 0, null, 'any', 'flukes, second treatment' ),
					self::step( 'Praziquantel 3', 'dose', 13, 0, null, 'any', 'flukes, third treatment' ),
					self::step( 'Freshwater bath, then move to the Clean Room', 'water_change', 16, 0, null, 'spa', 'copper and chloroquine come off; observation starts in the Clean Room (the sheet\'s day 15)' ),
				)
			),
			'Trifecta'       => array(
				self::feed_step(),
				self::step( 'Metronidazole + Kanamycin + Furan-2', 'dose', 1, 0, null, 'any', 'the antibiotic combo for sick fish (Spectrogram stands in for the Furan-2): day 1' ),
				self::step( 'Furan-2', 'dose', 2, 2, 14, 'any', 'the even days: 2, 4, 6, 8, 10, 12, 14' ),
				self::step( '25 % water change, then the combo', 'water_change', 3, 2, 15, 'any', 'the odd days: 3, 5, 7, 9, 11, 13, 15 — change a quarter of the water, then re-dose the combo' ),
			),
		);
	}

	/**
	 * The seeded steps of one template name, or null when the name is not
	 * a seed (Reset in Settings restores this; a custom template resets to
	 * the daily feeding alone).
	 *
	 * @param string $name Template name.
	 * @return array[]|null
	 */
	public static function seed_template( $name ) {
		$templates = self::templates();
		$name      = self::template_name( $name );
		return isset( $templates[ $name ] ) ? $templates[ $name ] : null;
	}

	/**
	 * A clean template name: trimmed, single spaces, no tags, at most
	 * MAX_NAME characters ('' when nothing is left).
	 *
	 * @param mixed $name Raw name.
	 * @return string
	 */
	public static function template_name( $name ) {
		if ( ! is_scalar( $name ) ) {
			return '';
		}
		$name = trim( preg_replace( '/\s+/', ' ', strip_tags( (string) $name ) ) );
		return (string) substr( $name, 0, self::MAX_NAME );
	}

	/**
	 * The protocol option in its current shape — { default, templates } —
	 * from whatever is stored: the new shape (every template normalised,
	 * nameless or extra ones dropped, the default made to exist), an older
	 * bare steps array (it becomes the "14 Day CM" template next to the
	 * other four seeds), or nothing at all (the seeds).
	 *
	 * @param mixed $raw The stored option.
	 * @return array{default: string, templates: array<string, array[]>}
	 */
	public static function normalize_option( $raw ) {
		$seeds = self::templates();
		if ( ! is_array( $raw ) ) {
			return array(
				'default'   => self::DEFAULT_TEMPLATE,
				'templates' => $seeds,
			);
		}

		if ( ! isset( $raw['templates'] ) || ! is_array( $raw['templates'] ) ) {
			// The old option: one bare list of steps = the schedule Jeff edited.
			$templates                            = $seeds;
			$templates[ self::DEFAULT_TEMPLATE ] = self::normalize( $raw );
			return array(
				'default'   => self::DEFAULT_TEMPLATE,
				'templates' => $templates,
			);
		}

		$templates = array();
		foreach ( $raw['templates'] as $name => $steps ) {
			$name = self::template_name( $name );
			if ( '' === $name || isset( $templates[ $name ] ) ) {
				continue;
			}
			$templates[ $name ] = self::normalize( $steps );
			if ( count( $templates ) >= self::MAX_TEMPLATES ) {
				break;
			}
		}
		if ( ! $templates ) {
			$templates = $seeds;
		}

		$default = isset( $raw['default'] ) ? self::template_name( $raw['default'] ) : '';
		if ( ! isset( $templates[ $default ] ) ) {
			$default = isset( $templates[ self::DEFAULT_TEMPLATE ] ) ? self::DEFAULT_TEMPLATE : (string) array_key_first( $templates );
		}

		return array(
			'default'   => $default,
			'templates' => $templates,
		);
	}

	/**
	 * The template a building runs: its own schedule when set and existing,
	 * else the default (an unknown name falls back, never to nothing).
	 *
	 * @param array      $building  Building row (schedule).
	 * @param array|null $protocols normalize_option() — null reads the option through Settings.
	 * @return string
	 */
	public static function template_for( array $building, $protocols = null ) {
		$protocols = self::resolve_protocols( $protocols );
		$name      = self::template_name( isset( $building['schedule'] ) ? $building['schedule'] : '' );
		if ( '' !== $name && isset( $protocols['templates'][ $name ] ) ) {
			return $name;
		}
		return (string) $protocols['default'];
	}

	/**
	 * The steps a building runs (see template_for()).
	 *
	 * @param array      $building  Building row (schedule).
	 * @param array|null $protocols normalize_option() — null reads the option through Settings.
	 * @return array[]
	 */
	public static function steps_for( array $building, $protocols = null ) {
		$protocols = self::resolve_protocols( $protocols );
		$name      = self::template_for( $building, $protocols );
		return isset( $protocols['templates'][ $name ] ) ? $protocols['templates'][ $name ] : array();
	}

	/**
	 * @param array|null $protocols Option or null.
	 * @return array
	 */
	private static function resolve_protocols( $protocols ) {
		if ( is_array( $protocols ) && isset( $protocols['templates'] ) ) {
			return $protocols;
		}
		if ( null === $protocols && class_exists( __NAMESPACE__ . '\\Settings' ) ) {
			return Settings::protocols();
		}
		return self::normalize_option( $protocols );
	}

	/* ============================================================== */
	/*  Medications                                                    */
	/* ============================================================== */

	/**
	 * The medication a label or note names, by its names (whole words, any
	 * case): "Copper Power to 2.0" → copper, "Dosed Metro" → metro,
	 * "Praziquantel 1" → prazi; the one named FIRST when several are
	 * ("Metronidazole 5 g — Cu 2.3" is a metro dose, not copper); a retired
	 * medication is still found; null when none is named.
	 *
	 * @param string $text Step label, log note or a typed name.
	 * @return string|null Key of the medication (Medications::current()).
	 */
	public static function medication_key( $text ) {
		return Medications::key_for( $text, Medications::current() );
	}

	/**
	 * The display name of a medication key ('' for an unknown key).
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public static function medication_label( $key ) {
		return Medications::label( $key, Medications::current() );
	}

	/**
	 * The amount of a medication dosed per gallon for a water volume, in
	 * the sensible unit: gallons × the rate, one decimal from 1 up and two
	 * below, a weight in grams from 0.1 g up and in milligrams below
	 * (Dose::plan()). Null for a medication dosed to a level (copper) or
	 * typed, a retired or unknown one, or no volume.
	 *
	 * @param string $medication Key.
	 * @param float  $gallons    Gallons.
	 * @return array{amount: float, unit: string}|null
	 */
	public static function dose_suggestion( $medication, $gallons ) {
		$row = Medications::get( (string) $medication, Medications::current() );
		if ( ! $row || ! empty( $row['retired'] ) || 'per_gallon' !== $row['mode'] ) {
			return null;
		}
		$plan = Dose::plan( $row, array( 'gallons' => $gallons ) );
		if ( 'ok' !== $plan['state'] ) {
			return null;
		}
		return array(
			'amount' => $plan['amount'],
			'unit'   => $plan['unit'],
		);
	}

	/**
	 * "Metronidazole 5.1 g" — what a dose log's note starts with and the
	 * toast starts with (an unknown medication key is shown as typed).
	 *
	 * @param string $medication Key (or a name).
	 * @param float  $amount     Amount.
	 * @param string $unit       Unit.
	 * @return string
	 */
	public static function dose_text( $medication, $amount, $unit ) {
		$label = self::medication_label( $medication );
		if ( '' === $label ) {
			$label = trim( (string) $medication );
		}
		$text = number_format( round( (float) $amount, 2 ), 2, '.', '' );
		if ( false !== strpos( $text, '.' ) ) {
			$text = rtrim( rtrim( $text, '0' ), '.' );
		}
		return trim( $label . ' ' . $text . ' ' . trim( (string) $unit ) );
	}

	/**
	 * Whether a step is the copper test — a 'test' step whose label names
	 * copper (or Cu). A copper reading logged today ticks it off, so the
	 * chip does not stay open after "521 copper 2.4".
	 *
	 * @param array $step Step.
	 * @return bool
	 */
	public static function is_copper_test( array $step ) {
		return 'test' === (string) ( $step['kind'] ?? '' ) && 1 === preg_match( '/copper|\bcu\b/i', (string) ( $step['label'] ?? '' ) );
	}

	/**
	 * One step.
	 *
	 * @param string   $label Label.
	 * @param string   $kind  feed|dose|test|water_change|other.
	 * @param int      $day   First day (1 = check-in day).
	 * @param int      $every Repeat every N days (0 = once).
	 * @param int|null $until Last day of the repeat (null = open).
	 * @param string   $where any|spa|clean.
	 * @param string   $note  Hint.
	 * @return array
	 */
	public static function step( $label, $kind, $day, $every = 0, $until = null, $where = 'any', $note = '' ) {
		return array(
			'label' => (string) $label,
			'kind'  => (string) $kind,
			'day'   => (int) $day,
			'every' => (int) $every,
			'until' => null === $until ? null : (int) $until,
			'where' => (string) $where,
			'note'  => (string) $note,
		);
	}

	/**
	 * Clean a raw template (from the settings form or the option): every
	 * step typed and clamped, empty labels dropped, at most MAX_STEPS.
	 *
	 * @param mixed $raw Steps.
	 * @return array[]
	 */
	public static function normalize( $raw ) {
		$out = array();
		foreach ( (array) $raw as $step ) {
			if ( ! is_array( $step ) ) {
				continue;
			}
			$label = isset( $step['label'] ) && is_scalar( $step['label'] ) ? trim( (string) $step['label'] ) : '';
			if ( '' === $label ) {
				continue;
			}
			$kind  = isset( $step['kind'] ) && in_array( (string) $step['kind'], self::KINDS, true ) ? (string) $step['kind'] : 'other';
			$where = isset( $step['where'] ) && in_array( (string) $step['where'], self::WHERES, true ) ? (string) $step['where'] : 'any';
			$day   = isset( $step['day'] ) && is_numeric( $step['day'] ) ? (int) $step['day'] : 1;
			$day   = max( 1, min( self::MAX_DAY, $day ) );
			$every = isset( $step['every'] ) && is_numeric( $step['every'] ) ? (int) $step['every'] : 0;
			$every = max( 0, min( 60, $every ) );
			$until = isset( $step['until'] ) && is_numeric( $step['until'] ) && '' !== (string) $step['until'] ? (int) $step['until'] : null;
			if ( null !== $until ) {
				$until = max( $day, min( self::MAX_DAY, $until ) );
			}
			if ( 0 === $every ) {
				$until = null;
			}
			$note  = isset( $step['note'] ) && is_scalar( $step['note'] ) ? trim( (string) $step['note'] ) : '';
			$one   = self::step( substr( $label, 0, 80 ), $kind, $day, $every, $until, $where, substr( $note, 0, 200 ) );
			$out[] = isset( $step['rule'] ) ? self::with_rule( $one, $step['rule'], $out ) : $one;
			if ( count( $out ) >= self::MAX_STEPS ) {
				break;
			}
		}
		return $out;
	}

	/* ============================================================== */
	/*  A day given by a rule (0.46.41)                                */
	/* ============================================================== */

	/**
	 * A step with a rule for its day (pure). The rule, cleaned:
	 * { type: 'weekday', weekday: 1 (Monday) – 7 (Sunday), for } or
	 * { type: 'after', days: 1 up, step: the name of a step above it, for };
	 * for = how many days a repeat goes on, the step's own day being the
	 * first (null = no last day, or done once). The step's ordinary day and
	 * until become the latest the rule can give (0.46.40 reads only those).
	 * A rule that cannot be read — no such weekday, a followed step that is
	 * not above it — is left out: the step keeps the day number it has.
	 *
	 * @param array   $step  An ordinary step (normalize()).
	 * @param mixed   $rule  Raw rule.
	 * @param array[] $above The steps above it, normalised.
	 * @return array
	 */
	private static function with_rule( array $step, $rule, array $above ) {
		if ( ! is_array( $rule ) ) {
			return $step;
		}
		$whole = static function ( $key ) use ( $rule ) {
			return isset( $rule[ $key ] ) && is_scalar( $rule[ $key ] ) && 1 === preg_match( '/^\d{1,4}$/', trim( (string) $rule[ $key ] ) ) ? (int) $rule[ $key ] : 0;
		};
		$type = (string) ( is_scalar( $rule['type'] ?? null ) ? $rule['type'] : '' );
		if ( 'weekday' === $type && $whole( 'weekday' ) >= 1 && $whole( 'weekday' ) <= 7 ) {
			$day  = self::LAST_WEEKDAY;
			$kept = array(
				'type'    => 'weekday',
				'weekday' => $whole( 'weekday' ),
			);
		} elseif ( 'after' === $type && $whole( 'days' ) >= 1 ) {
			$at = self::followed( $above, $rule['step'] ?? '' );
			if ( null === $at ) {
				return $step;
			}
			$day  = (int) $above[ $at ]['day'] + $whole( 'days' );
			$kept = array(
				'type' => 'after',
				'days' => $whole( 'days' ),
				'step' => (string) $above[ $at ]['label'],
			);
		} else {
			return $step;
		}
		if ( $day > self::MAX_DAY ) {
			return $step;
		}
		$for           = (int) $step['every'] > 0 && $whole( 'for' ) >= 1 ? min( $whole( 'for' ), self::MAX_DAY - $day + 1 ) : null;
		$step['day']   = $day;
		$step['until'] = null === $for ? null : $day + $for - 1;
		$step['rule']  = $kept + array( 'for' => $for );
		return $step;
	}

	/**
	 * The step a chain follows: the nearest one above with that name (case
	 * and spacing aside), or null.
	 *
	 * @param array[] $above Steps above it.
	 * @param mixed   $name  The name.
	 * @return int|null Its index in $above.
	 */
	private static function followed( array $above, $name ) {
		$key = is_scalar( $name ) ? self::tick_key( substr( trim( (string) $name ), 0, 80 ) ) : '';
		if ( '' === $key ) {
			return null;
		}
		foreach ( array_reverse( array_keys( $above ) ) as $at ) {
			if ( self::tick_key( (string) ( $above[ $at ]['label'] ?? '' ) ) === $key ) {
				return $at;
			}
		}
		return null;
	}

	/**
	 * The steps that follow one directly (a chain on it), by index (pure).
	 *
	 * @param array[] $steps Steps (normalize()).
	 * @param int     $index The followed step.
	 * @return int[]
	 */
	public static function followers( array $steps, $index ) {
		$steps = array_values( $steps );
		$out   = array();
		foreach ( $steps as $at => $step ) {
			if ( $at > (int) $index && 'after' === (string) ( $step['rule']['type'] ?? '' ) && self::followed( array_slice( $steps, 0, $at ), $step['rule']['step'] ) === (int) $index ) {
				$out[] = $at;
			}
		}
		return $out;
	}

	/**
	 * The days a schedule's rules give for one real day 1, in words (pure):
	 * "Copper test day 8 (Wed 12-16-26) · Bath day 14 (Tue 12-22-26)". ''
	 * when no step has a rule, or there is no day 1.
	 *
	 * @param array[] $steps Steps (normalize()).
	 * @param string  $start Day 1, Y-m-d.
	 * @return string
	 */
	public static function days_line( array $steps, $start ) {
		if ( ! self::has_rules( $steps ) || ! Replay::is_date( (string) $start ) ) {
			return '';
		}
		$steps = array_values( $steps );
		$parts = array();
		foreach ( self::resolve( $steps, $start ) as $at => $real ) {
			if ( isset( $steps[ $at ]['rule'] ) ) {
				$on      = Replay::add_days( (string) $start, (int) $real['day'] - 1 );
				/* translators: 1: step, 2: day number, 3: weekday, 4: date */
				$parts[] = sprintf( __( '%1$s day %2$d (%3$s %4$s)', 'fishotel-misc-plugin' ), (string) $real['label'], (int) $real['day'], self::weekday_name( self::weekday_of( $on ), true ), \FisHotel\Misc\Dates::us( $on ) );
			}
		}
		return implode( ' · ', $parts );
	}

	/**
	 * Whether any step of a schedule gives its day by a rule.
	 *
	 * @param array[] $steps Steps.
	 * @return bool
	 */
	public static function has_rules( array $steps ) {
		foreach ( $steps as $step ) {
			if ( is_array( $step ) && isset( $step['rule'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * THE place that turns a schedule and a QT start into ordinary steps
	 * with day numbers (pure): "the first Wednesday after QT start" is the
	 * day number of that Wednesday (AFTER: a QT that starts on a Wednesday
	 * has it a week later, day 8), "6 days after <step>" that step's day + 6
	 * (its first day, when it repeats). A repeat goes on from the day the
	 * step falls on. A schedule without a rule comes back as it is.
	 *
	 * With no QT start there is no such day: the steps with a rule are left
	 * out (nothing of them is due on any day).
	 *
	 * Give it the WHOLE schedule (a chain looks at the steps above it) and
	 * the QT start of the group it is read for: two groups in one water have
	 * their own.
	 *
	 * @param array[] $steps Steps (normalize()).
	 * @param string  $start Day 1, Y-m-d: the group's QT start (a temporary tank's treatment start).
	 * @return array[] Steps without 'rule'.
	 */
	public static function resolve( array $steps, $start ) {
		if ( ! self::has_rules( $steps ) ) {
			return $steps;
		}
		$known = Replay::is_date( (string) $start );
		$out   = array();
		$above = array();
		foreach ( $steps as $step ) {
			if ( ! is_array( $step ) || ! isset( $step['rule'] ) ) {
				$out[]   = $step;
				$above[] = $step;
				continue;
			}
			$rule = (array) $step['rule'];
			unset( $step['rule'] );
			if ( ! $known ) {
				continue;
			}
			if ( 'weekday' === (string) ( $rule['type'] ?? '' ) ) {
				$step['day'] = 1 + self::days_to( (string) $start, (int) $rule['weekday'] );
			} else {
				$at          = self::followed( $above, $rule['step'] ?? '' );
				$step['day'] = null === $at ? (int) $step['day'] : (int) $above[ $at ]['day'] + (int) $rule['days'];
			}
			$step['until'] = isset( $rule['for'] ) ? (int) $step['day'] + (int) $rule['for'] - 1 : null;
			$out[]         = $step;
			$above[]       = $step;
		}
		return $out;
	}

	/**
	 * How many days after a date the first given weekday comes, 1–7 (never
	 * the date itself).
	 *
	 * @param string $ymd     Y-m-d.
	 * @param int    $weekday 1 (Monday) – 7 (Sunday).
	 * @return int
	 */
	private static function days_to( $ymd, $weekday ) {
		$days = ( (int) $weekday - self::weekday_of( $ymd ) + 7 ) % 7;
		return 0 === $days ? 7 : $days;
	}

	/**
	 * The weekday of a calendar date, 1 (Monday) – 7 (Sunday): no clock and
	 * no zone in it, so no daylight-saving change moves it.
	 *
	 * @param string $ymd Y-m-d.
	 * @return int
	 */
	public static function weekday_of( $ymd ) {
		return (int) gmdate( 'N', (int) strtotime( (string) $ymd . ' 00:00:00 UTC' ) );
	}

	/**
	 * One QT start of each weekday, Monday first.
	 *
	 * @return string[] Y-m-d.
	 */
	public static function week_starts() {
		$out = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$out[] = Replay::add_days( self::A_MONDAY, $i );
		}
		return $out;
	}

	/**
	 * A weekday's name.
	 *
	 * @param int  $weekday 1 (Monday) – 7 (Sunday).
	 * @param bool $short   "Wed" instead of "Wednesday".
	 * @return string
	 */
	public static function weekday_name( $weekday, $short = false ) {
		$names = array(
			1 => array( __( 'Monday', 'fishotel-misc-plugin' ), __( 'Mon', 'fishotel-misc-plugin' ) ),
			2 => array( __( 'Tuesday', 'fishotel-misc-plugin' ), __( 'Tue', 'fishotel-misc-plugin' ) ),
			3 => array( __( 'Wednesday', 'fishotel-misc-plugin' ), __( 'Wed', 'fishotel-misc-plugin' ) ),
			4 => array( __( 'Thursday', 'fishotel-misc-plugin' ), __( 'Thu', 'fishotel-misc-plugin' ) ),
			5 => array( __( 'Friday', 'fishotel-misc-plugin' ), __( 'Fri', 'fishotel-misc-plugin' ) ),
			6 => array( __( 'Saturday', 'fishotel-misc-plugin' ), __( 'Sat', 'fishotel-misc-plugin' ) ),
			7 => array( __( 'Sunday', 'fishotel-misc-plugin' ), __( 'Sun', 'fishotel-misc-plugin' ) ),
		);
		return $names[ max( 1, min( 7, (int) $weekday ) ) ][ $short ? 1 : 0 ];
	}

	/**
	 * A rule in words: "first Wednesday after QT start", "6 days after
	 * Copper test", with ", every 2 days for 5 days" (or ", then daily")
	 * when it repeats.
	 * '' for a step with a day number. In a temporary tank day 1 is its
	 * treatment start, and the words say that: "first Wednesday after
	 * treatment start".
	 *
	 * @param array $step Step.
	 * @param bool  $tank Whether it is a temporary tank's.
	 * @return string
	 */
	public static function rule_text( array $step, $tank = false ) {
		if ( ! isset( $step['rule'] ) ) {
			return '';
		}
		$rule = (array) $step['rule'];
		if ( 'weekday' === (string) ( $rule['type'] ?? '' ) ) {
			$text = sprintf(
				/* translators: %s: weekday */
				$tank ? __( 'first %s after treatment start', 'fishotel-misc-plugin' ) : __( 'first %s after QT start', 'fishotel-misc-plugin' ),
				self::weekday_name( (int) $rule['weekday'] )
			);
		} else {
			/* translators: 1: days, 2: step */
			$text = sprintf( _n( '%1$d day after %2$s', '%1$d days after %2$s', (int) $rule['days'], 'fishotel-misc-plugin' ), (int) $rule['days'], (string) $rule['step'] );
		}
		$every = (int) ( $step['every'] ?? 0 );
		if ( $every > 0 ) {
			/* translators: %d: days */
			$often = 1 === $every ? __( 'daily', 'fishotel-misc-plugin' ) : sprintf( __( 'every %d days', 'fishotel-misc-plugin' ), $every );
			$text .= isset( $rule['for'] )
				/* translators: 1: "daily" or "every 2 days", 2: days in all, the first one counted */
				? ', ' . sprintf( _n( '%1$s for %2$d day', '%1$s for %2$d days', (int) $rule['for'], 'fishotel-misc-plugin' ), $often, (int) $rule['for'] )
				/* translators: %s: "daily" or "every 2 days" */
				: ', ' . sprintf( __( 'then %s', 'fishotel-misc-plugin' ), $often );
		}
		return $text;
	}

	/**
	 * What a schedule's rules mean in a real week, one line for every QT
	 * start day, worked out by resolve() itself: "Copper test, Bath — QT
	 * start Mon: day 3 and day 9 (Wed, Tue) · Tue: day 2 and day 8 · …".
	 * The weekdays are said again only where they are others. '' when no
	 * step has a rule.
	 *
	 * @param array[] $steps Steps (normalize()).
	 * @return string
	 */
	public static function week_line( array $steps ) {
		$names = array();
		foreach ( $steps as $at => $step ) {
			if ( isset( $step['rule'] ) ) {
				$names[ $at ] = (string) $step['label'];
			}
		}
		if ( ! $names ) {
			return '';
		}
		$parts = array();
		$said  = null;
		foreach ( self::week_starts() as $start ) {
			$real  = self::resolve( array_values( $steps ), $start );
			$days  = array();
			$on    = array();
			$index = 0;
			foreach ( $steps as $at => $step ) {
				if ( isset( $names[ $at ] ) ) {
					$day    = (int) $real[ $index ]['day'];
					/* translators: %d: day number */
					$days[] = sprintf( __( 'day %d', 'fishotel-misc-plugin' ), $day );
					$on[]   = self::weekday_name( self::weekday_of( Replay::add_days( $start, $day - 1 ) ), true );
				}
				$index++;
			}
			$last  = array_pop( $days );
			$text  = $days ? implode( ', ', $days ) . ' ' . __( 'and', 'fishotel-misc-plugin' ) . ' ' . $last : $last;
			$text  = self::weekday_name( self::weekday_of( $start ), true ) . ': ' . $text;
			if ( $on !== $said ) {
				$text .= ' (' . implode( ', ', $on ) . ')';
				$said  = $on;
			}
			$parts[] = $text;
		}
		return implode( ', ', $names ) . ' — ' . __( 'QT start', 'fishotel-misc-plugin' ) . ' ' . implode( ' · ', $parts );
	}

	/**
	 * The rows of a schedule editor as steps (pure): what Settings and a
	 * temporary tank's own schedule post. A row says how its day is given
	 * in 'when': 'day' (or nothing: the day number, as before 0.46.41),
	 * 'weekday' (with 'weekday' 1–7) or 'after' (with 'after_days' and
	 * 'after', the KEY of the row it follows: a followed step renamed in the
	 * same save keeps its chain). 'until' of such a row counts from the day
	 * the step falls on. A rule that cannot hold is never dropped quietly:
	 * errors says which step and why, and nothing is to be saved.
	 *
	 * @param mixed $rows Rows, in order.
	 * @return array{steps: array[], errors: string[]}
	 */
	public static function from_form( $rows ) {
		$rows   = is_array( $rows ) ? $rows : array();
		$text   = static function ( $row, $key ) {
			return is_array( $row ) && isset( $row[ $key ] ) && is_scalar( $row[ $key ] ) ? trim( (string) $row[ $key ] ) : '';
		};
		$errors = array();
		$out    = array();
		$above  = array(); // Row key => its name, the rows read so far.
		$asked  = array(); // Names of the steps that must keep a rule.
		foreach ( $rows as $key => $row ) {
			$label = substr( $text( $row, 'label' ), 0, 80 );
			$when  = $text( $row, 'when' );
			if ( '' === $label ) {
				continue;
			}
			if ( 'weekday' !== $when && 'after' !== $when ) {
				if ( '' !== $when ) {
					unset( $row['rule'] ); // A day number.
				}
				$out[]                  = $row;
				$above[ (string) $key ] = $label;
				continue;
			}
			$until = $text( $row, 'until' );
			$rule  = array(
				'type' => $when,
				'for'  => $until,
			);
			$why   = '';
			if ( 'weekday' === $when ) {
				$rule['weekday'] = $text( $row, 'weekday' );
				if ( 1 !== preg_match( '/^[1-7]$/', $rule['weekday'] ) ) {
					/* translators: %s: step */
					$why = sprintf( __( '"%s": choose the weekday.', 'fishotel-misc-plugin' ), $label );
				}
			} else {
				$ref          = $text( $row, 'after' );
				$rule['days'] = $text( $row, 'after_days' );
				$rule['step'] = $above[ $ref ] ?? '';
				if ( '' === $rule['step'] ) {
					$why = '' !== $ref && isset( $rows[ $ref ] ) && '' !== $text( $rows[ $ref ], 'label' )
						/* translators: %s: step */
						? sprintf( __( '"%s" can only follow a step above it in the list.', 'fishotel-misc-plugin' ), $label )
						/* translators: %s: step */
						: sprintf( __( '"%s" follows a step that is not in the list any more. Choose the step it follows, or give it a day number.', 'fishotel-misc-plugin' ), $label );
				} elseif ( count( array_keys( array_map( array( __CLASS__, 'tick_key' ), $above ), self::tick_key( $rule['step'] ), true ) ) > 1 ) {
					/* translators: 1: step, 2: the name two steps have */
					$why = sprintf( __( '"%1$s" follows "%2$s", and two steps above it have that name. Give them different names.', 'fishotel-misc-plugin' ), $label, $rule['step'] );
				} elseif ( 1 !== preg_match( '/^[1-9]\d{0,3}$/', $rule['days'] ) ) {
					/* translators: 1: step, 2: the step it follows */
					$why = sprintf( __( '"%1$s": type how many days after "%2$s", a whole number from 1 up.', 'fishotel-misc-plugin' ), $label, $rule['step'] );
				}
			}
			if ( '' === $why && '' !== $until && (int) $text( $row, 'every' ) > 0 && 1 !== preg_match( '/^[1-9]\d{0,3}$/', $until ) ) {
				/* translators: %s: step */
				$why = sprintf( __( '"%s": Until is how many days it goes on, a whole number from 1 up, or empty.', 'fishotel-misc-plugin' ), $label );
			}
			if ( '' !== $why ) {
				$errors[] = $why;
				$out[]    = array_merge( $row, array( 'rule' => null ) );
			} else {
				$out[]               = array_merge( $row, array( 'rule' => $rule ) );
				$asked[ count( $out ) - 1 ] = $label;
			}
			$above[ (string) $key ] = $label;
		}

		$steps = self::normalize( $out );
		foreach ( $errors ? array() : $asked as $at => $label ) {
			if ( ! isset( $steps[ $at ] ) ) {
				continue; // Past the most steps a schedule holds: cut off, as ever.
			}
			$rule = $steps[ $at ]['rule'] ?? null;
			if ( null === $rule || ( null !== $rule['for'] && (int) $rule['for'] < (int) $out[ $at ]['rule']['for'] ) ) {
				/* translators: 1: step, 2: last day */
				$errors[] = sprintf( __( '"%1$s" could fall after day %2$d. A step falls on day 1 to %2$d.', 'fishotel-misc-plugin' ), $label, self::MAX_DAY );
			}
		}
		return array(
			'steps'  => $steps,
			'errors' => $errors,
		);
	}

	/**
	 * Whether a step is due on a day number.
	 *
	 * @param array $step Step.
	 * @param int   $day  Day number.
	 * @return bool
	 */
	public static function is_due( array $step, $day ) {
		$day   = (int) $day;
		$start = (int) ( $step['day'] ?? 1 );
		$every = (int) ( $step['every'] ?? 0 );
		$until = isset( $step['until'] ) && null !== $step['until'] ? (int) $step['until'] : null;

		if ( $day < 1 || $day < $start ) {
			return false;
		}
		if ( $day === $start ) {
			return true;
		}
		if ( $every <= 0 ) {
			return false;
		}
		if ( null !== $until && $day > $until ) {
			return false;
		}
		return 0 === ( $day - $start ) % $every;
	}

	/**
	 * Whether a step applies in an area.
	 *
	 * @param array  $step Step.
	 * @param string $area clean|spa.
	 * @return bool
	 */
	public static function applies( array $step, $area ) {
		$where = (string) ( $step['where'] ?? 'any' );
		return 'any' === $where || '' === (string) $area || $where === (string) $area;
	}

	/**
	 * The steps due on a day in an area, template order.
	 *
	 * @param array[] $steps Template.
	 * @param int     $day   Day number.
	 * @param string  $area  clean|spa ('' = any).
	 * @return array[]
	 */
	public static function due( array $steps, $day, $area = '' ) {
		$out = array();
		foreach ( $steps as $step ) {
			if ( self::is_due( $step, $day ) && self::applies( $step, $area ) ) {
				$out[] = $step;
			}
		}
		return $out;
	}

	/**
	 * The to-do of one tank today: feeding once per tank with live fish
	 * (kind 'feed', regardless of day), then every other due step per
	 * stay. Each item carries a stable key so a tank log can tick it off.
	 *
	 * @param array[] $steps  Template.
	 * @param array[] $stays  The tank's open stays (id, species, qty_live, checkin_date, day).
	 * @param string  $today  Site date.
	 * @param string  $area   The tank's area.
	 * @param array[] $done   Tank logs of today (kind, note) — the tank's own and its building's:
	 *                        a tick-off's note is the item key; a 'copper' log ticks the copper
	 *                        test by itself; a 'dose' log ticks the due dose steps that name the
	 *                        same medication (by alias).
	 * @return array[] key, label, kind, note, stay_id, species, day, done.
	 */
	public static function todo( array $steps, array $stays, $today, $area = '', array $done = array() ) {
		$out    = array();
		$ticked = array();
		$copper = false;
		$dosed  = array();
		foreach ( $done as $log ) {
			$note = (string) ( $log['note'] ?? '' );
			$kind = (string) ( $log['kind'] ?? '' );
			$ticked[ self::tick_key( $note ) ] = true;
			if ( 'copper' === $kind ) {
				$copper = true;
			}
			if ( 'dose' === $kind ) {
				$medication = self::medication_key( $note );
				if ( null !== $medication ) {
					$dosed[ $medication ] = true;
				}
			}
		}

		$live = array();
		foreach ( $stays as $stay ) {
			if ( (int) ( $stay['qty_live'] ?? 0 ) > 0 ) {
				$live[] = $stay;
			}
		}
		if ( ! $live ) {
			return $out;
		}

		foreach ( $steps as $step ) {
			if ( 'feed' !== (string) ( $step['kind'] ?? '' ) || ! self::applies( $step, $area ) ) {
				continue;
			}
			$label = (string) $step['label'];
			$out[] = array(
				'key'     => self::tick_key( $label ),
				'label'   => $label,
				'kind'    => 'feed',
				'note'    => (string) ( $step['note'] ?? '' ),
				'stay_id' => null,
				'species' => '',
				'day'     => null,
				'done'    => isset( $ticked[ self::tick_key( $label ) ] ),
			);
		}

		foreach ( $live as $stay ) {
			$day = isset( $stay['day'] ) && null !== $stay['day'] ? (int) $stay['day'] : Replay::day_number( (string) ( $stay['checkin_date'] ?? '' ), (string) $today );
			if ( null === $day ) {
				continue;
			}
			// Each group on its own day 1 (a rule for a step's day gives two groups in one water two days).
			foreach ( self::due( self::resolve( $steps, Replay::add_days( (string) $today, 1 - $day ) ), $day, $area ) as $step ) {
				if ( 'feed' === (string) $step['kind'] ) {
					continue;
				}
				$label = (string) $step['label'];
				$key   = self::tick_key( $label . ' #' . (int) ( $stay['id'] ?? 0 ) );
				$is_done = isset( $ticked[ $key ] ) || ( $copper && self::is_copper_test( $step ) );
				if ( ! $is_done && $dosed && 'dose' === (string) $step['kind'] ) {
					$medication = self::medication_key( $label );
					$is_done    = null !== $medication && isset( $dosed[ $medication ] );
				}
				$out[] = array(
					'key'     => $key,
					'label'   => $label,
					'kind'    => (string) $step['kind'],
					'note'    => (string) ( $step['note'] ?? '' ),
					'stay_id' => (int) ( $stay['id'] ?? 0 ),
					'species' => (string) ( $stay['species'] ?? '' ),
					'day'     => $day,
					'done'    => $is_done,
				);
			}
		}

		return $out;
	}

	/**
	 * The note a tick-off log carries, and the key both sides compare.
	 *
	 * @param string $label Step label (+ ' #stay' for a per-stay step).
	 * @return string
	 */
	public static function tick_key( $label ) {
		return strtolower( trim( preg_replace( '/\s+/', ' ', (string) $label ) ) );
	}

	/**
	 * ok / low / none for a copper reading against the floor.
	 *
	 * @param float|null $reading Last reading (null = none).
	 * @param float      $floor   Minimum (2.25).
	 * @return string
	 */
	public static function copper_state( $reading, $floor ) {
		if ( null === $reading || ! is_numeric( $reading ) ) {
			return 'none';
		}
		return (float) $reading + 0.0001 >= (float) $floor ? 'ok' : 'low';
	}

	/**
	 * "Copper test · test · days 2–14, daily · Spa".
	 *
	 * @param array $step Step.
	 * @return string
	 */
	public static function describe( array $step ) {
		$day   = (int) ( $step['day'] ?? 1 );
		$every = (int) ( $step['every'] ?? 0 );
		$until = isset( $step['until'] ) && null !== $step['until'] ? (int) $step['until'] : null;

		if ( isset( $step['rule'] ) ) {
			$when = self::rule_text( $step );
		} elseif ( $every <= 0 ) {
			$when = 'day ' . $day;
		} else {
			$when = 'days ' . $day . '–' . ( null === $until ? '…' : $until ) . ', ' . ( 1 === $every ? 'daily' : 'every ' . $every . ' days' );
		}
		$where = (string) ( $step['where'] ?? 'any' );
		$place = 'any' === $where ? 'anywhere' : Layout::area_label( $where );

		return (string) ( $step['label'] ?? '' ) . ' · ' . str_replace( '_', ' ', (string) ( $step['kind'] ?? 'other' ) ) . ' · ' . $when . ' · ' . $place;
	}
}
